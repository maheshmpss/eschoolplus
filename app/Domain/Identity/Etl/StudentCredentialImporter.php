<?php

declare(strict_types=1);

namespace App\Domain\Identity\Etl;

use App\Support\Etl\Models\QuarantineRecord;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Loads the legacy `username_password_student` plaintext credentials into the
 * Slice 2 `student_credentials` table — the deferred Slice-1 security load
 * (dictionary §9, B.1#1 / S-1). Passwords are hashed (never stored/derivable in
 * plaintext) and `must_reset` forced, so the legacy plaintext can never
 * authenticate after cutover.
 *
 * Resolution (deny-direction): the legacy `student_id` resolves to a student via
 * `students.legacy_student_id` (= legacy `numStudentID`). Because that legacy id
 * is many-to-many (cross-school splits — ADR-011), a credential is loaded ONLY
 * when it resolves to exactly one imported student. Zero matches
 * (`credential_no_student`), multiple matches (`credential_ambiguous_student`)
 * and within-school username collisions (`credential_duplicate_username`) are
 * quarantined, never guessed.
 *
 * Dry-run first (HALT b): writes nothing, only the reconciliation report.
 * Idempotent (upsert by student_id; quarantine for the run-key is replaced).
 */
final class StudentCredentialImporter
{
    public const RUN_KEY = 'student-credentials-import';

    public const SOURCE_TABLE = 'username_password_student';

    public function __construct(private readonly StudentCredentialLoader $loader) {}

    /**
     * @return array<string, mixed>
     */
    public function import(string $connection = 'legacy', bool $dryRun = true, ?Closure $log = null): array
    {
        $log ??= static fn (string $m) => null;

        $legacy = DB::connection($connection);
        $sourceRows = (int) $legacy->table(self::SOURCE_TABLE)->count();

        // legacy numStudentID => [student.id, …] (cross-school splits share the id).
        $byLegacyId = DB::table('students')
            ->whereNotNull('legacy_student_id')
            ->get(['id', 'school_id', 'legacy_student_id'])
            ->groupBy('legacy_student_id');

        if (! $dryRun) {
            QuarantineRecord::query()->where('run_key', self::RUN_KEY)->delete();
        }

        $loaded = 0;
        $reasons = ['credential_no_student' => 0, 'credential_ambiguous_student' => 0, 'credential_duplicate_username' => 0];
        $seenUsernames = [];

        $log("Streaming {$sourceRows} legacy credentials from {$connection}.".self::SOURCE_TABLE.' …');

        foreach ($legacy->table(self::SOURCE_TABLE)->orderBy('id')->cursor() as $raw) {
            $row = (array) $raw;
            $sid = (int) trim((string) ($row['student_id'] ?? ''));
            $candidates = $sid === 0 ? collect() : ($byLegacyId[$sid] ?? collect());

            if ($candidates->count() === 0) {
                $reasons['credential_no_student']++;
                $this->quarantine($dryRun, $row, 'credential_no_student', "No imported student for legacy numStudentID {$sid}");

                continue;
            }
            if ($candidates->count() > 1) {
                $reasons['credential_ambiguous_student']++;
                $this->quarantine($dryRun, $row, 'credential_ambiguous_student', "Legacy numStudentID {$sid} resolves to {$candidates->count()} students (cross-school)");

                continue;
            }

            $student = $candidates->first();
            $loginName = trim((string) ($row['login_name'] ?? ''));
            $username = $loginName !== '' ? $loginName : (string) $student->id;

            $usernameKey = $student->school_id.'|'.$username;
            if (isset($seenUsernames[$usernameKey])) {
                $reasons['credential_duplicate_username']++;
                $this->quarantine($dryRun, $row, 'credential_duplicate_username', "Username '{$username}' already used in school {$student->school_id}");

                continue;
            }
            $seenUsernames[$usernameKey] = true;

            if (! $dryRun) {
                // Hash only on the live load (bcrypt is expensive; dry-run skips it).
                $staged = $this->loader->stage($row);
                DB::table('student_credentials')->upsert([[
                    'school_id' => $student->school_id,
                    'student_id' => $student->id,
                    'username' => $username,
                    'password' => $staged['password'],
                    'parent_password' => $staged['parent_password'],
                    'must_reset' => true,
                    'legacy_student_id' => $sid,
                    'legacy_year' => $staged['legacy_year'] !== '' ? $staged['legacy_year'] : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]], ['student_id'], ['school_id', 'username', 'password', 'parent_password', 'must_reset', 'legacy_student_id', 'legacy_year', 'updated_at']);
            }
            $loaded++;
        }

        $quarantined = array_sum($reasons);

        return [
            'dry_run' => $dryRun,
            'source_rows' => $sourceRows,
            'loaded' => $loaded,
            'quarantined' => $quarantined,
            'accounted_for' => $loaded + $quarantined,
            'reconciles' => ($loaded + $quarantined) === $sourceRows,
            'quarantine_by_reason' => $reasons,
        ];
    }

    /** @param array<string, mixed> $row */
    private function quarantine(bool $dryRun, array $row, string $reasonCode, string $reason): void
    {
        if ($dryRun) {
            return;
        }

        // Never persist the plaintext password into the quarantine payload.
        unset($row['password'], $row['parent_password']);

        QuarantineRecord::query()->create([
            'run_key' => self::RUN_KEY,
            'source_table' => self::SOURCE_TABLE,
            'target_table' => 'student_credentials',
            'record_key' => (string) ($row['id'] ?? ''),
            'reason_code' => $reasonCode,
            'reason' => $reason,
            'payload' => $row,
        ]);
    }
}
