<?php

declare(strict_types=1);

namespace App\Domain\Students\Etl;

use App\Domain\Identity\Etl\LegacyValueCleaner;
use App\Support\Etl\Models\EtlRun;
use App\Support\Etl\Models\QuarantineRecord;
use App\Support\Tenancy\Models\AcademicYear;
use App\Support\Tenancy\Models\School;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The "import existing school data" onboarding feature for students (Slice 2 —
 * ADR-009/010/011/013). Reads the read-only legacy `student_master`, collapses
 * the clean `(school, GR)` per-year rows into one `students` identity + N
 * `student_enrolments`, and quarantines every dirty/ambiguous row with a reason
 * code. Reconciles all source rows (imported + quarantined + junk = total).
 *
 * Not the EtlPipeline (which is row→row): the collapse needs cross-row grouping,
 * so rows are streamed in `(numSchoolCode, numGRNO, txtYear)` order — making each
 * clean `(school, GR)` group contiguous — and flushed per group.
 *
 * Dry-run first (HALT b): `import(dryRun: true)` writes nothing, only the
 * reconciliation report. The live load is idempotent (upserts; quarantine for the
 * run-key is replaced), so re-running is safe (B.8).
 */
final class LegacyStudentImporter
{
    public const RUN_KEY = 'students-import';

    public const SOURCE_TABLE = 'student_master';

    /** Columns read from the legacy god table (only what we map). */
    private const COLUMNS = [
        'numAutStudentID', 'numStudentID', 'numGRNO', 'txtGRNO', 'numSchoolCode', 'txtYear',
        'txtStudentName', 'txtFullNAme', 'txtSurname', 'txtGender', 'dtDOB', 'txtBirthPlace',
        'txtNationality', 'txtMotherTongue', 'txtReligion', 'txtCategory', 'txtCaste',
        'txtBloodGroup', 'txtAadharCardNo', 'numStandard', 'txtDivision', 'numRollNo',
        'dtAdminDate', 'blNewAdmsn', 'blSchoolLeft', 'dtSchoolLeft', 'txtReason',
        'txtFatherName', 'txtMotherName', 'txtFMobileNo', 'txtMMobileNo', 'txtFemailID',
        'txtMemailID', 'txtFProfession', 'txtMProfession', 'numAnnualIncome',
        'txtAddress', 'txtFlatNo', 'txtBldgName', 'txtRoadName', 'txtArea', 'txtCity', 'txtpincode',
        'txtTaluka', 'txtDistrict', 'txtState', 'numWeight', 'numHeight', 'blDisabled',
        'txtDisability', 'blBusFacility', 'txtBusStop', 'txtBusNo', 'mode_of_transport',
    ];

    public function __construct(private readonly LegacyValueCleaner $cleaner) {}

    public function import(string $connection = 'legacy', bool $dryRun = true, ?Closure $log = null): StudentImportReport
    {
        $log ??= static fn (string $m) => null;
        $report = new StudentImportReport;
        $report->dryRun = $dryRun;

        $legacy = DB::connection($connection);
        $report->sourceRows = (int) $legacy->table(self::SOURCE_TABLE)->count();

        $schoolMap = School::query()->whereNotNull('legacy_school_code')->pluck('id', 'legacy_school_code')->all();
        $crossSchoolIds = $this->crossSchoolStudentIds($legacy);
        $multiNameIds = $this->multiNameStudentIds($legacy);

        if (! $dryRun) {
            QuarantineRecord::query()->where('run_key', self::RUN_KEY)->delete();
        }

        $yearCache = [];
        $group = [];
        $currentKey = null;

        $flush = function () use (&$group, &$currentKey, $dryRun, &$yearCache, $connection, $report): void {
            $this->flushGroup($group, $dryRun, $yearCache, $connection, $report);
            $group = [];
            $currentKey = null;
        };

        $log("Streaming {$report->sourceRows} legacy rows from {$connection}.".self::SOURCE_TABLE.' …');

        $rows = $legacy->table(self::SOURCE_TABLE)
            ->select(self::COLUMNS)
            ->orderBy('numSchoolCode')
            ->orderBy('numGRNO')
            ->orderBy('txtYear')
            ->cursor();

        foreach ($rows as $raw) {
            $row = (array) $raw;
            [$disposition, $detail] = $this->classify($row, $schoolMap);

            if ($disposition === 'clean') {
                $key = $detail.'-'.((int) $row['numGRNO']);
                if ($key !== $currentKey) {
                    $flush();
                    $currentKey = $key;
                }
                $row['__school_id'] = $detail;
                $group[] = $row;

                continue;
            }

            // Any non-clean row closes an open clean group (groups are contiguous).
            $flush();

            if ($disposition === 'junk') {
                $report->junk();
                $this->writeQuarantine($dryRun, $row, 'junk_empty_row', 'Empty row: no student id, GR, year or name');

                continue;
            }

            $this->tagAmbiguity($row, $crossSchoolIds, $multiNameIds, $report);
            $report->quarantine($detail);
            $this->writeQuarantine($dryRun, $row, $detail, $this->reasonText($detail, $row));
        }

        $flush();

        $this->recordRun($dryRun, $report);

        return $report;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, int>  $schoolMap  legacy_school_code => school_id
     * @return array{0: string, 1: int|string} [disposition, school_id|reason_code]
     */
    private function classify(array $row, array $schoolMap): array
    {
        $sid = (int) ($row['numStudentID'] ?? 0);
        $gr = (int) ($row['numGRNO'] ?? 0);
        $school = (int) ($row['numSchoolCode'] ?? 0);
        $year = trim((string) ($row['txtYear'] ?? ''));
        $name = trim((string) ($row['txtStudentName'] ?? '')) ?: trim((string) ($row['txtFullNAme'] ?? ''));

        // 1. Wholly-empty junk (no id, no GR, no year, no name).
        if ($sid === 0 && $gr === 0 && $year === '' && $name === '') {
            return ['junk', 'junk_empty_row'];
        }

        // 2. School not resolvable to a known tenant (incl. legacy code 0).
        if (! isset($schoolMap[$school])) {
            return ['quarantine', 'unresolved_school'];
        }

        // 3. No clean, school-scoped GR → cannot form the natural key.
        if ($gr <= 0) {
            return ['quarantine', 'missing_gr_number'];
        }

        return ['clean', (int) $schoolMap[$school]];
    }

    /**
     * Collapse one clean (school, GR) group into a single identity + N enrolments.
     *
     * @param  list<array<string, mixed>>  $group  ordered ascending by txtYear
     * @param  array<string, int>  $yearCache
     */
    private function flushGroup(array $group, bool $dryRun, array &$yearCache, string $connection, StudentImportReport $report): void
    {
        if ($group === []) {
            return;
        }

        // The most recent year's row is the canonical identity (freshest data).
        $canonical = $group[count($group) - 1];
        $schoolId = (int) $canonical['__school_id'];
        $gr = (string) (int) $canonical['numGRNO'];

        $studentId = null;
        if (! $dryRun) {
            $studentId = $this->upsertStudent($schoolId, $gr, $canonical);
            $this->replaceSatellites($studentId);
            $this->buildSatellites($studentId, $schoolId, $canonical, $report, $yearCache);
        } else {
            $this->countSatellites($canonical, $report);
        }

        $report->studentsCreated++;

        foreach ($group as $row) {
            $yearId = $this->resolveYear((string) $row['txtYear'], $dryRun, $yearCache);
            if ($yearId === null) {
                $report->quarantine('unparseable_year');
                $this->writeQuarantine($dryRun, $row, 'unparseable_year', "Year '{$row['txtYear']}' is not parseable");

                continue;
            }

            if (! $dryRun) {
                $this->upsertEnrolment($studentId, $schoolId, $yearId, $row);
            }
            $report->rowsImported++;
            $report->enrolmentsCreated++;
        }
    }

    /** @param array<string, mixed> $row */
    private function upsertStudent(int $schoolId, string $gr, array $row): int
    {
        DB::table('students')->upsert([[
            'school_id' => $schoolId,
            'gr_number' => $gr,
            'full_name' => $this->fit($this->name($row), 200),
            'last_name' => $this->fit($this->cleaner->text($row['txtSurname'] ?? null), 100),
            'gender' => $this->gender($row['txtGender'] ?? null),
            'date_of_birth' => $this->safeDate($row['dtDOB'] ?? null),
            'birth_place' => $this->fit($this->cleaner->text($row['txtBirthPlace'] ?? null), 120),
            'nationality' => $this->fit($this->cleaner->text($row['txtNationality'] ?? null), 60),
            'mother_tongue' => $this->fit($this->cleaner->text($row['txtMotherTongue'] ?? null), 60),
            'religion' => $this->fit($this->cleaner->text($row['txtReligion'] ?? null), 60),
            'category' => $this->fit($this->cleaner->text($row['txtCategory'] ?? null), 60),
            'caste' => $this->fit($this->cleaner->text($row['txtCaste'] ?? null), 80),
            'blood_group' => $this->bloodGroup($row['txtBloodGroup'] ?? null),
            'aadhaar_number' => $this->digits($row['txtAadharCardNo'] ?? null, 16),
            'status' => $this->toBool($row['blSchoolLeft'] ?? null) ? 'left' : 'active',
            'left_on' => $this->safeDate($row['dtSchoolLeft'] ?? null),
            'left_reason' => $this->fit($this->cleaner->text($row['txtReason'] ?? null), 255),
            'legacy_student_id' => (int) ($row['numStudentID'] ?? 0) ?: null,
            'legacy_gr_number' => (int) ($row['numGRNO'] ?? 0) ?: null,
            'legacy_school_code' => (int) ($row['numSchoolCode'] ?? 0) ?: null,
            'legacy_row_id' => (int) ($row['numAutStudentID'] ?? 0) ?: null,
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['school_id', 'gr_number'], [
            'full_name', 'last_name', 'gender', 'date_of_birth', 'birth_place', 'nationality',
            'mother_tongue', 'religion', 'category', 'caste', 'blood_group', 'aadhaar_number',
            'status', 'left_on', 'left_reason', 'legacy_student_id', 'legacy_row_id', 'updated_at',
        ]);

        return (int) DB::table('students')->where('school_id', $schoolId)->where('gr_number', $gr)->value('id');
    }

    /** @param array<string, mixed> $row */
    private function upsertEnrolment(int $studentId, int $schoolId, int $yearId, array $row): void
    {
        DB::table('student_enrolments')->upsert([[
            'school_id' => $schoolId,
            'academic_year_id' => $yearId,
            'student_id' => $studentId,
            'standard_label' => $this->fit($this->cleaner->text($row['numStandard'] ?? null), 60),
            'division_label' => $this->fit($this->cleaner->text($row['txtDivision'] ?? null), 30),
            'roll_number' => (int) round((float) ($row['numRollNo'] ?? 0)) ?: null,
            'status' => $this->toBool($row['blSchoolLeft'] ?? null) ? 'left' : 'enrolled',
            'is_new_admission' => $this->toBool($row['blNewAdmsn'] ?? null),
            'admitted_on' => $this->safeDate($row['dtAdminDate'] ?? null),
            'legacy_row_id' => (int) ($row['numAutStudentID'] ?? 0) ?: null,
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['school_id', 'academic_year_id', 'student_id'], [
            'standard_label', 'division_label', 'roll_number', 'status',
            'is_new_admission', 'admitted_on', 'legacy_row_id', 'updated_at',
        ]);
    }

    private function replaceSatellites(int $studentId): void
    {
        foreach (['student_guardians', 'student_contacts', 'student_addresses', 'student_medical', 'student_transport_assignments'] as $table) {
            DB::table($table)->where('student_id', $studentId)->delete();
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, int>  $yearCache
     */
    private function buildSatellites(int $studentId, int $schoolId, array $row, StudentImportReport $report, array &$yearCache): void
    {
        foreach ([['father', 'txtFatherName', 'txtFMobileNo', 'txtFemailID', 'txtFProfession'],
            ['mother', 'txtMotherName', 'txtMMobileNo', 'txtMemailID', 'txtMProfession']] as [$rel, $nameCol, $mobileCol, $emailCol, $profCol]) {
            $name = $this->cleaner->text($row[$nameCol] ?? null);
            if ($name === null || $name === '') {
                continue;
            }
            DB::table('student_guardians')->insert([
                'school_id' => $schoolId, 'student_id' => $studentId, 'relation' => $rel, 'name' => $this->fit($name, 200),
                'occupation' => $this->fit($this->cleaner->text($row[$profCol] ?? null), 120),
                'mobile' => $this->digits($row[$mobileCol] ?? null, 30),
                'email' => $this->fit($this->cleaner->text($row[$emailCol] ?? null), 150),
                'annual_income' => $this->plausible($row['numAnnualIncome'] ?? null, 9_999_999_999),
                'is_primary' => $rel === 'father',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $report->guardiansCreated++;
        }

        $mobile = $this->digits($row['txtFMobileNo'] ?? null, 30);
        if ($mobile !== null) {
            DB::table('student_contacts')->insert([
                'school_id' => $schoolId, 'student_id' => $studentId, 'type' => 'mobile',
                'value' => $mobile, 'label' => 'Father', 'is_primary' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $report->contactsCreated++;
        }

        if ($this->hasAddress($row)) {
            DB::table('student_addresses')->insert([
                'school_id' => $schoolId, 'student_id' => $studentId, 'type' => 'residential',
                'line1' => $this->fit($this->cleaner->text($row['txtAddress'] ?? null)
                    ?? $this->joinNonEmpty([$row['txtFlatNo'] ?? null, $row['txtBldgName'] ?? null]), 255),
                'line2' => $this->fit($this->joinNonEmpty([$row['txtRoadName'] ?? null, $row['txtArea'] ?? null]), 255),
                'city' => $this->fit($this->cleaner->text($row['txtCity'] ?? null), 120),
                'taluka' => $this->fit($this->cleaner->text($row['txtTaluka'] ?? null), 120),
                'district' => $this->fit($this->cleaner->text($row['txtDistrict'] ?? null), 120),
                'state' => $this->fit($this->cleaner->text($row['txtState'] ?? null), 120),
                'pincode' => $this->digits($row['txtpincode'] ?? null, 12),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $report->addressesCreated++;
        }

        if ($this->hasMedical($row)) {
            DB::table('student_medical')->insert([
                'school_id' => $schoolId, 'student_id' => $studentId,
                'height_cm' => $this->plausible($row['numHeight'] ?? null, 300),  // decimal(5,2); drops junk like 1470
                'weight_kg' => $this->plausible($row['numWeight'] ?? null, 300),
                'blood_group' => $this->bloodGroup($row['txtBloodGroup'] ?? null),
                'is_disabled' => $this->toBool($row['blDisabled'] ?? null),
                'disability' => $this->fit($this->cleaner->text($row['txtDisability'] ?? null), 200),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $report->medicalCreated++;
        }

        if ($this->hasTransport($row)) {
            $yearId = $this->resolveYear((string) $row['txtYear'], false, $yearCache);
            if ($yearId !== null) {
                $mode = $this->cleaner->text($row['mode_of_transport'] ?? null);
                DB::table('student_transport_assignments')->insert([
                    'school_id' => $schoolId, 'academic_year_id' => $yearId, 'student_id' => $studentId,
                    'needs_transport' => $this->isVehicleMode($mode) || $this->toBool($row['blBusFacility'] ?? null),
                    'mode_of_transport' => $this->fit($mode, 60),
                    'bus_stop' => $this->fit($this->cleaner->text($row['txtBusStop'] ?? null), 150),
                    'bus_number' => $this->fit($this->cleaner->text($row['txtBusNo'] ?? null), 40),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $report->transportCreated++;
            }
        }
    }

    /** Dry-run counterpart of buildSatellites — counts without writing. @param array<string,mixed> $row */
    private function countSatellites(array $row, StudentImportReport $report): void
    {
        foreach (['txtFatherName', 'txtMotherName'] as $col) {
            $name = $this->cleaner->text($row[$col] ?? null);
            if ($name !== null && $name !== '') {
                $report->guardiansCreated++;
            }
        }
        if ($this->digits($row['txtFMobileNo'] ?? null, 30) !== null) {
            $report->contactsCreated++;
        }
        if ($this->hasAddress($row)) {
            $report->addressesCreated++;
        }
        if ($this->hasMedical($row)) {
            $report->medicalCreated++;
        }
        if ($this->hasTransport($row)) {
            $report->transportCreated++;
        }
    }

    /** @param array<string, int> $yearCache */
    private function resolveYear(string $txtYear, bool $dryRun, array &$yearCache): ?int
    {
        $txtYear = trim($txtYear);
        if (! preg_match('/^(\d{4})\d{2}$/', $txtYear, $m)) {
            return null;
        }
        $start = (int) $m[1];
        $label = sprintf('%d-%02d', $start, ($start + 1) % 100);

        if (isset($yearCache[$label])) {
            return $yearCache[$label];
        }

        if ($dryRun) {
            $existing = AcademicYear::query()->where('label', $label)->value('id');

            return $yearCache[$label] = (int) ($existing ?? 0) ?: -1; // -1 = would-create
        }

        $year = AcademicYear::query()->firstOrCreate(
            ['label' => $label],
            ['year_start' => $start, 'starts_on' => "{$start}-06-01", 'ends_on' => ($start + 1).'-04-30', 'is_visible' => true, 'is_current' => false],
        );

        return $yearCache[$label] = $year->id;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, bool>  $crossSchoolIds
     * @param  array<int, bool>  $multiNameIds
     */
    private function tagAmbiguity(array $row, array $crossSchoolIds, array $multiNameIds, StudentImportReport $report): void
    {
        $sid = (int) ($row['numStudentID'] ?? 0);
        if ($sid === 0) {
            return;
        }
        if (isset($crossSchoolIds[$sid])) {
            $report->tag('cross_school_ambiguous');
        }
        if (isset($multiNameIds[$sid])) {
            $report->tag('ambiguous_identity');
        }
    }

    /** @param array<string, mixed> $row */
    private function writeQuarantine(bool $dryRun, array $row, string $reasonCode, string $reason): void
    {
        if ($dryRun) {
            return;
        }

        QuarantineRecord::query()->create([
            'run_key' => self::RUN_KEY,
            'source_table' => self::SOURCE_TABLE,
            'target_table' => 'students',
            'record_key' => (string) ($row['numAutStudentID'] ?? ''),
            'reason_code' => $reasonCode,
            'reason' => $reason,
            'payload' => $row,
        ]);
    }

    private function recordRun(bool $dryRun, StudentImportReport $report): void
    {
        if ($dryRun) {
            return;
        }

        EtlRun::query()->updateOrCreate(
            ['run_key' => self::RUN_KEY],
            [
                'kind' => 'migrate',
                'source_table' => self::SOURCE_TABLE,
                'status' => 'completed',
                'records_read' => $report->sourceRows,
                'records_loaded' => $report->rowsImported,
                'records_quarantined' => $report->rowsQuarantined + $report->rowsJunk,
                'summary' => $report->toArray(),
                'started_at' => Carbon::now(),
                'finished_at' => Carbon::now(),
            ],
        );
    }

    /** @return array<int, bool> numStudentID values appearing under >1 school */
    private function crossSchoolStudentIds(Connection $legacy): array
    {
        return $legacy->table(self::SOURCE_TABLE)
            ->where('numStudentID', '!=', 0)->whereNotNull('numStudentID')
            ->groupBy('numStudentID')->havingRaw('count(distinct numSchoolCode) > 1')
            ->pluck('numStudentID')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    /** @return array<int, bool> numStudentID values mapping to >1 distinct name */
    private function multiNameStudentIds(Connection $legacy): array
    {
        return $legacy->table(self::SOURCE_TABLE)
            ->where('numStudentID', '!=', 0)->whereNotNull('numStudentID')
            ->groupBy('numStudentID')->havingRaw('count(distinct txtStudentName) > 1')
            ->pluck('numStudentID')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    private function reasonText(string $reasonCode, array $row): string
    {
        return match ($reasonCode) {
            'unresolved_school' => "School code {$row['numSchoolCode']} does not resolve to a known school",
            'missing_gr_number' => 'No school-scoped GR number (numGRNO is 0/null)',
            default => $reasonCode,
        };
    }

    /** @param array<string, mixed> $row */
    private function name(array $row): string
    {
        $name = $this->cleaner->text($row['txtStudentName'] ?? null)
            ?: $this->cleaner->text($row['txtFullNAme'] ?? null);

        return $name !== null && $name !== '' ? $name : 'Unknown';
    }

    private function gender(mixed $value): ?string
    {
        $v = strtolower(trim((string) $value));

        return match (true) {
            str_starts_with($v, 'm') => 'male',
            str_starts_with($v, 'f') => 'female',
            $v === '' => null,
            default => 'other',
        };
    }

    private function safeDate(mixed $value): ?string
    {
        try {
            return $this->cleaner->date($value);
        } catch (Throwable) {
            // LegacyValueCleaner::date throws RejectRecord on unparseable input;
            // a bad DOB is non-fatal here — store null and carry on.
            return null;
        }
    }

    /** Defensive truncation so a single over-long dirty value never aborts the import. */
    private function fit(?string $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }

        return mb_substr($value, 0, $max);
    }

    /**
     * Normalise the legacy free-text blood group (B+, "B positive", "B+ve",
     * "O +ve", "AB positiv", …) to a standard code. Path B: design the field
     * correctly rather than inherit the mess. Unrecognised → null.
     */
    private function bloodGroup(mixed $value): ?string
    {
        $v = strtoupper(trim((string) $this->cleaner->text($value)));
        if ($v === '') {
            return null;
        }

        $group = match (true) {
            str_contains($v, 'AB') => 'AB',
            str_starts_with($v, 'A') => 'A',
            str_starts_with($v, 'B') => 'B',
            str_starts_with($v, 'O') => 'O',
            default => null,
        };
        if ($group === null) {
            return null;
        }

        $rh = match (true) {
            str_contains($v, '-') || str_contains($v, 'NEG') => '-',
            str_contains($v, '+') || str_contains($v, 'POS') => '+',
            default => '',
        };

        return $group.$rh;
    }

    /** A positive numeric value within a plausible cap, else null (drops junk/overflow). */
    private function plausible(mixed $value, float $max): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }
        $n = (float) $value;

        return $n > 0 && $n <= $max ? $n : null;
    }

    private function digits(mixed $value, int $max): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value);

        return $digits === null || $digits === '' ? null : substr($digits, 0, $max);
    }

    private function toBool(mixed $value): bool
    {
        return in_array((string) $value, ['1', 'true', 'yes', 'Y', 'y'], true);
    }

    /** @param array<int, mixed> $parts */
    private function joinNonEmpty(array $parts): ?string
    {
        $clean = array_filter(array_map(fn ($p) => trim((string) $this->cleaner->text($p)), $parts), fn ($p) => $p !== '');

        return $clean === [] ? null : implode(', ', $clean);
    }

    /** @param array<string, mixed> $row */
    private function hasAddress(array $row): bool
    {
        foreach (['txtAddress', 'txtFlatNo', 'txtBldgName', 'txtRoadName', 'txtArea', 'txtCity', 'txtpincode', 'txtDistrict', 'txtState'] as $c) {
            if (trim((string) ($row[$c] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $row */
    private function hasTransport(array $row): bool
    {
        return trim((string) ($row['mode_of_transport'] ?? '')) !== ''
            || trim((string) ($row['txtBusStop'] ?? '')) !== ''
            || trim((string) ($row['txtBusNo'] ?? '')) !== ''
            || $this->toBool($row['blBusFacility'] ?? null);
    }

    /** A real vehicle assignment (not "Walking"/"Walk"). */
    private function isVehicleMode(?string $mode): bool
    {
        if ($mode === null) {
            return false;
        }

        return ! in_array(strtolower(trim($mode)), ['', 'walking', 'walk', 'self'], true);
    }

    /** @param array<string, mixed> $row */
    private function hasMedical(array $row): bool
    {
        return ((float) ($row['numHeight'] ?? 0)) > 0
            || ((float) ($row['numWeight'] ?? 0)) > 0
            || $this->toBool($row['blDisabled'] ?? null)
            || trim((string) ($row['txtBloodGroup'] ?? '')) !== '';
    }
}
