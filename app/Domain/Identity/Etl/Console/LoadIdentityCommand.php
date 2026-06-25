<?php

declare(strict_types=1);

namespace App\Domain\Identity\Etl\Console;

use App\Domain\Identity\Access\RoleDerivation;
use App\Domain\Identity\Etl\LegacyValueCleaner;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Idempotent Slice 1 identity + organisation load. Reads the read-only legacy
 * database and upserts into the app database (invariant B.8 — every step is a
 * re-runnable upsert; running twice yields the same result).
 *
 * Order (field-mapping dictionary §"migration order"):
 *   boards (de-dup) → designations → schools (collapse per-year rows) → users
 *   (+ staff_profiles) → role assignment (§4a derivation).
 *
 * Security: bcrypt `users.password` is carried verbatim (Laravel verifies
 * bcrypt); `password_text` is never read. Writes go through the query builder,
 * not Eloquent, so the carried hash is not re-hashed.
 *
 * Student/parent credentials and the external-grant schemes are explicitly NOT
 * loaded here — they are gated to Slice 2 (see ReconcileGrantsCommand and the
 * StudentCredentialLoader).
 */
final class LoadIdentityCommand extends Command
{
    protected $signature = 'identity:load-slice1 {--connection=legacy}';

    protected $description = 'Idempotently load legacy identity + org (boards, designations, schools, users, staff_profiles) and assign derived roles';

    private RoleDerivation $derivation;

    private LegacyValueCleaner $clean;

    public function handle(): int
    {
        $this->derivation = new RoleDerivation;
        $this->clean = new LegacyValueCleaner;

        // Ensure the role/permission model exists (idempotent) before assigning.
        Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\RbacSeeder', '--force' => true]);
        Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\Slice1AccessSeeder', '--force' => true]);

        $legacy = DB::connection((string) $this->option('connection'));
        $app = DB::connection();

        $boards = $this->loadBoards($legacy, $app);
        $designations = $this->loadDesignations($legacy, $app);
        $schools = $this->loadSchools($legacy, $app, $boards['by_legacy_id']);

        $users = $this->loadUsers($legacy, $app, $schools['by_code']);
        $assignments = $this->assignRolesAndProfiles($legacy, $designations['by_name']);

        $this->table(['Step', 'Read', 'Loaded', 'Notes'], [
            ['boards', $boards['read'], $boards['loaded'], 'de-duped on name'],
            ['designations', $designations['read'], $designations['loaded'], ''],
            ['schools', $schools['read'], $schools['loaded'], 'collapsed per-year rows'],
            ['users', $users['read'], $users['loaded'], $users['multi_school'].' multi-school (primary), '.$users['null_email'].' email→null'],
            ['roles assigned', $assignments['roles'], $assignments['roles'], $assignments['no_role'].' no-role (quarantined)'],
            ['staff_profiles', $assignments['profiles'], $assignments['profiles'], ''],
        ]);

        $this->info('Slice 1 identity load complete (idempotent).');

        return self::SUCCESS;
    }

    /**
     * @return array{read: int, loaded: int, by_legacy_id: array<int, int>}
     */
    private function loadBoards(Connection $legacy, Connection $app): array
    {
        $rows = $legacy->table('board')->orderBy('board_id')->get();
        $byName = [];

        foreach ($rows as $row) {
            $name = trim((string) $row->board_name);
            if ($name === '') {
                continue;
            }

            $app->table('boards')->updateOrInsert(
                ['name' => $name],
                ['legacy_id' => (int) $row->board_id, 'updated_at' => now(), 'created_at' => now()],
            );
        }

        // legacy board_id → app board id (every legacy id, via the de-duped name).
        $appBoards = $app->table('boards')->pluck('id', 'name');
        $byLegacyId = [];
        foreach ($rows as $row) {
            $name = trim((string) $row->board_name);
            if ($name !== '' && isset($appBoards[$name])) {
                $byLegacyId[(int) $row->board_id] = (int) $appBoards[$name];
            }
        }

        return ['read' => $rows->count(), 'loaded' => $app->table('boards')->count(), 'by_legacy_id' => $byLegacyId];
    }

    /**
     * @return array{read: int, loaded: int, by_name: array<string, int>}
     */
    private function loadDesignations(Connection $legacy, Connection $app): array
    {
        $rows = $legacy->table('designation_master')->orderBy('designation_master_id')->get();

        foreach ($rows as $row) {
            $name = trim((string) $row->designation);
            if ($name === '') {
                continue;
            }

            $app->table('designations')->updateOrInsert(
                ['name' => $name],
                [
                    'type' => $this->normaliseDesignationType((string) $row->designation_type),
                    'legacy_id' => (int) $row->designation_master_id,
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }

        $byName = [];
        foreach ($app->table('designations')->get(['id', 'name']) as $d) {
            $byName[strtoupper((string) $d->name)] = (int) $d->id;
        }

        return ['read' => $rows->count(), 'loaded' => $app->table('designations')->count(), 'by_name' => $byName];
    }

    /**
     * @param  array<int, int>  $boardByLegacyId
     * @return array{read: int, loaded: int, by_code: array<int, int>}
     */
    private function loadSchools(Connection $legacy, Connection $app, array $boardByLegacyId): array
    {
        // Ordered so the most recent per-year row wins the upsert (collapse F7).
        $rows = $legacy->table('school_master')->orderBy('school_master_id')->get();

        foreach ($rows as $row) {
            $code = (int) $row->numSchoolCode;
            if ($code <= 0) {
                continue;
            }

            $app->table('schools')->updateOrInsert(
                ['legacy_school_code' => $code],
                [
                    'name' => $this->clean->text((string) $row->txtSchoolName) ?: ('School '.$code),
                    'code' => 'SCH'.str_pad((string) $code, 2, '0', STR_PAD_LEFT),
                    'code_prefix' => $this->clean->text((string) ($row->txtPrefix ?? '')) ?: null,
                    'email' => $this->clean->text((string) ($row->txteMailID ?? '')) ?: null,
                    'phone' => trim((string) ($row->txtPhoneNo ?? '')) ?: null,
                    'board_id' => $boardByLegacyId[(int) $row->board_id] ?? null,
                    'is_active' => true,
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }

        $byCode = [];
        foreach ($app->table('schools')->whereNotNull('legacy_school_code')->get(['id', 'legacy_school_code']) as $s) {
            $byCode[(int) $s->legacy_school_code] = (int) $s->id;
        }

        return ['read' => $rows->count(), 'loaded' => count($byCode), 'by_code' => $byCode];
    }

    /**
     * @param  array<int, int>  $schoolByCode
     * @return array{read: int, loaded: int, multi_school: int, null_email: int}
     */
    private function loadUsers(Connection $legacy, Connection $app, array $schoolByCode): array
    {
        $rows = $legacy->table('users')->orderBy('user_id')->get();

        // Email is not a unique credential in legacy — null any shared/placeholder
        // address so the app's unique index holds and login stays on username.
        $emailCounts = [];
        foreach ($rows as $row) {
            $email = strtolower(trim((string) $row->email));
            if ($email !== '') {
                $emailCounts[$email] = ($emailCounts[$email] ?? 0) + 1;
            }
        }

        $multiSchool = 0;
        $nullEmail = 0;

        foreach ($rows as $row) {
            [$schoolId, $isMulti] = $this->resolvePrimarySchool((string) $row->numSchoolCode, $schoolByCode);
            $multiSchool += $isMulti ? 1 : 0;

            $email = strtolower(trim((string) $row->email));
            $keepEmail = $email !== '' && ($emailCounts[$email] ?? 0) === 1;
            if (! $keepEmail && $email !== '') {
                $nullEmail++;
            }

            $createdAt = $this->validDate($row->created_at ?? null) ?? now();

            $app->table('users')->updateOrInsert(
                ['legacy_user_id' => (int) $row->user_id],
                [
                    'school_id' => $schoolId,
                    'name' => $this->clean->text((string) $row->fullname) ?: trim((string) $row->username),
                    'username' => trim((string) $row->username),
                    'email' => $keepEmail ? $email : null,
                    'password' => (string) $row->password, // bcrypt carried verbatim (not re-hashed)
                    'is_active' => (int) ($row->account_status ?? 0) === 1,
                    'legacy_role_id' => isset($row->role_id) ? (int) $row->role_id : null,
                    'updated_at' => $createdAt,
                    'created_at' => $createdAt,
                ],
            );
        }

        return ['read' => $rows->count(), 'loaded' => $app->table('users')->whereNotNull('legacy_user_id')->count(), 'multi_school' => $multiSchool, 'null_email' => $nullEmail];
    }

    /**
     * Assign the derived role (§4a) and build the staff HR profile for each
     * migrated user. Idempotent: syncRoles replaces, staff_profiles upserts.
     *
     * @param  array<string, int>  $designationByName
     * @return array{roles: int, no_role: int, profiles: int}
     */
    private function assignRolesAndProfiles(Connection $legacy, array $designationByName): array
    {
        $legacyUsers = $legacy->table('users')->orderBy('user_id')->get()->keyBy('user_id');
        $appUsers = User::query()->whereNotNull('legacy_user_id')->get(['id', 'legacy_user_id']);

        $roles = 0;
        $noRole = 0;
        $profiles = 0;

        foreach ($appUsers as $appUser) {
            $legacyRow = $legacyUsers->get($appUser->legacy_user_id);
            if ($legacyRow === null) {
                continue;
            }

            $derived = $this->derivation->derive((array) $legacyRow);

            if ($derived->role !== null) {
                $appUser->syncRoles([$derived->role]);
                $roles++;
            } else {
                $appUser->syncRoles([]); // quarantined, no role — explicit, idempotent
                $noRole++;
            }

            $userType = strtolower(trim((string) ($legacyRow->user_type ?? '')));
            if (in_array($userType, ['staff', 'internal'], true)) {
                $this->upsertStaffProfile($appUser->id, $legacyRow, $designationByName);
                $profiles++;
            }
        }

        return ['roles' => $roles, 'no_role' => $noRole, 'profiles' => $profiles];
    }

    /**
     * @param  array<string, int>  $designationByName
     */
    private function upsertStaffProfile(int $userId, object $row, array $designationByName): void
    {
        $designation = strtoupper(trim((string) ($row->staff_designation ?? '')));

        DB::table('staff_profiles')->updateOrInsert(
            ['user_id' => $userId],
            [
                'designation_id' => $designationByName[$designation] ?? null,
                'staff_type' => trim((string) ($row->staff_type ?? '')) ?: null,
                'qualification' => $this->clean->text((string) ($row->staff_qualification ?? '')) ?: null,
                'address' => $this->clean->text((string) ($row->staff_address ?? '')) ?: null,
                'phone' => trim((string) ($row->staff_phone_no ?? '')) ?: null,
                'residence_phone' => trim((string) ($row->staff_res_no ?? '')) ?: null,
                'father_phone' => trim((string) ($row->staff_father_no ?? '')) ?: null,
                'aadhar_no' => trim((string) ($row->staff_aadhar_no ?? '')) ?: null,
                'pan_no' => trim((string) ($row->staff_pan_no ?? '')) ?: null,
                'date_of_birth' => $this->validDate($row->staff_dob ?? null),
                'marital_status' => trim((string) ($row->staff_marital_status ?? '')) ?: null,
                'caste' => trim((string) ($row->staff_caste ?? '')) ?: null,
                'sub_caste' => trim((string) ($row->staff_sub_caste ?? '')) ?: null,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    /**
     * Resolve the primary (first) school from a legacy numSchoolCode that may be
     * a single code or a CSV of codes (multi-school users). Returns [schoolId|null,
     * isMultiSchool].
     *
     * @param  array<int, int>  $schoolByCode
     * @return array{0: int|null, 1: bool}
     */
    private function resolvePrimarySchool(string $codeCsv, array $schoolByCode): array
    {
        $codes = array_values(array_filter(array_map('trim', explode(',', $codeCsv)), static fn (string $c): bool => $c !== '' && ctype_digit($c)));
        $isMulti = count($codes) > 1;

        foreach ($codes as $code) {
            if (isset($schoolByCode[(int) $code])) {
                return [$schoolByCode[(int) $code], $isMulti];
            }
        }

        return [null, $isMulti];
    }

    private function normaliseDesignationType(string $type): ?string
    {
        $type = strtolower(trim($type));

        return match (true) {
            str_contains($type, 'non') => 'nonteaching',
            $type === 'teaching' => 'teaching',
            default => $type ?: null,
        };
    }

    private function validDate(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        if ($value === '' || str_starts_with($value, '0000')) {
            return null;
        }

        return $value;
    }
}
