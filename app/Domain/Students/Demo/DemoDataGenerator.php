<?php

declare(strict_types=1);

namespace App\Domain\Students\Demo;

use App\Support\Tenancy\Models\AcademicYear;
use App\Support\Tenancy\Models\School;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Production-scale synthetic student data generator (ADR-012).
 *
 * Designed for VOLUME and IDEMPOTENCY, not for per-row Eloquent niceties:
 *  - writes go through chunked query-builder upserts / bulk inserts (the
 *    LoadIdentityCommand pattern) so a tenant can be populated to tens of
 *    thousands of students in seconds — the scale the speed targets are asserted
 *    against (PRODUCT_PRINCIPLES §1);
 *  - `school_id` is written explicitly (bulk inserts bypass the tenant
 *    auto-stamp), keeping every row correctly tenant-scoped (B.1#9 / §4);
 *  - re-running is safe: students upsert on (school_id, gr_number) and each
 *    student's child rows are replaced, so counts never drift (B.8).
 *
 * It is deliberately NOT the importer: this is coherent synthetic data; the
 * legacy import (clean-path collapse + quarantine) is a separate harness.
 */
final class DemoDataGenerator
{
    /** @var list<string> */
    private const MALE_NAMES = [
        'Aarav', 'Vivaan', 'Aditya', 'Arjun', 'Rohan', 'Kabir', 'Ishaan', 'Reyansh',
        'Yash', 'Krishna', 'Dev', 'Aryan', 'Soham', 'Atharv', 'Veer', 'Om',
    ];

    /** @var list<string> */
    private const FEMALE_NAMES = [
        'Aanya', 'Diya', 'Saanvi', 'Ananya', 'Aadhya', 'Pari', 'Myra', 'Sara',
        'Ira', 'Riya', 'Navya', 'Kiara', 'Anika', 'Prisha', 'Tara', 'Avni',
    ];

    /** @var list<string> */
    private const SURNAMES = [
        'Sharma', 'Patel', 'Desai', 'Joshi', 'Kulkarni', 'Mehta', 'Shah', 'Iyer',
        'Nair', 'Rao', 'Gupta', 'Verma', 'Reddy', 'Pillai', 'Bhat', 'Naik',
    ];

    /** @var list<string> */
    private const DIVISIONS = ['A', 'B', 'C', 'D'];

    /** @var list<string> */
    private const RELIGIONS = ['Hindu', 'Muslim', 'Christian', 'Jain', 'Sikh', 'Buddhist'];

    /** @var list<string> */
    private const CATEGORIES = ['OPEN', 'OBC', 'SC', 'ST', 'NT', 'EWS'];

    /** @var list<string> */
    private const BLOOD_GROUPS = ['A+', 'B+', 'O+', 'AB+', 'A-', 'B-', 'O-', 'AB-'];

    /**
     * @param  Closure(string):void|null  $log  progress sink
     * @return array<string, int> summary counts
     */
    public function generate(DemoSeedConfig $config, ?Closure $log = null): array
    {
        $log ??= static fn (string $m) => null;
        $now = Carbon::now()->toDateTimeString();

        $years = $this->ensureAcademicYears($config);
        $schools = $this->ensureSchools($config);

        $summary = [
            'schools' => count($schools),
            'academic_years' => count($years),
            'students' => 0,
            'enrolments' => 0,
            'guardians' => 0,
            'contacts' => 0,
            'addresses' => 0,
            'medical' => 0,
            'transport' => 0,
        ];

        foreach ($schools as $school) {
            $log("Seeding {$config->studentsPerSchool} students into {$school->code} …");
            $rollCursors = []; // "yearId|std|div" => next roll number, unique per class/year

            $produced = $this->seedSchool($config, $school, $years, $now, $rollCursors, $summary);
            $log("  → {$school->code}: {$produced} students");
        }

        return $summary;
    }

    /**
     * @param  list<AcademicYear>  $years
     * @param  array<string,int>  $rollCursors
     * @param  array<string,int>  $summary
     */
    private function seedSchool(
        DemoSeedConfig $config,
        School $school,
        array $years,
        string $now,
        array &$rollCursors,
        array &$summary,
    ): int {
        $prefix = $school->code_prefix ?: 'STU';
        $produced = 0;

        for ($offset = 0; $offset < $config->studentsPerSchool; $offset += $config->chunkSize) {
            $count = min($config->chunkSize, $config->studentsPerSchool - $offset);

            // 1. Build + upsert the student identity rows for this chunk.
            $studentRows = [];
            $plans = []; // gr_number => generation plan for child rows
            for ($i = 0; $i < $count; $i++) {
                $n = $offset + $i + 1;
                $gr = sprintf('%s%06d', strtoupper($prefix), $n);
                $plan = $this->planStudent($n, $years, $config);
                $studentRows[] = $this->studentRow($school->id, $gr, $plan, $now);
                $plans[$gr] = $plan;
            }

            DB::table('students')->upsert(
                $studentRows,
                ['school_id', 'gr_number'],
                ['full_name', 'first_name', 'last_name', 'gender', 'date_of_birth',
                    'nationality', 'mother_tongue', 'religion', 'category', 'blood_group',
                    'status', 'updated_at'],
            );

            // 2. Resolve the surrogate ids for this chunk.
            $grNumbers = array_keys($plans);
            $idByGr = DB::table('students')
                ->where('school_id', $school->id)
                ->whereIn('gr_number', $grNumbers)
                ->pluck('id', 'gr_number');

            $studentIds = $idByGr->values()->all();

            // 3. Replace child rows for these students (idempotent re-run).
            $this->clearChildren($studentIds);

            // 4. Build + bulk-insert child rows.
            $enrolments = $guardians = $contacts = $addresses = $medical = $transport = [];
            foreach ($plans as $gr => $plan) {
                $sid = $idByGr[$gr];
                $this->buildChildren(
                    $config, $school->id, $sid, $plan, $now, $rollCursors,
                    $enrolments, $guardians, $contacts, $addresses, $medical, $transport,
                );
            }

            $summary['enrolments'] += $this->bulkInsert('student_enrolments', $enrolments, $config->chunkSize);
            $summary['guardians'] += $this->bulkInsert('student_guardians', $guardians, $config->chunkSize);
            $summary['contacts'] += $this->bulkInsert('student_contacts', $contacts, $config->chunkSize);
            $summary['addresses'] += $this->bulkInsert('student_addresses', $addresses, $config->chunkSize);
            $summary['medical'] += $this->bulkInsert('student_medical', $medical, $config->chunkSize);
            $summary['transport'] += $this->bulkInsert('student_transport_assignments', $transport, $config->chunkSize);

            $summary['students'] += $count;
            $produced += $count;
        }

        return $produced;
    }

    /**
     * Decide a student's demographic + multi-year academic trajectory.
     *
     * @param  list<AcademicYear>  $years
     * @return array<string, mixed>
     */
    private function planStudent(int $n, array $years, DemoSeedConfig $config): array
    {
        // Deterministic per student index so a re-run reproduces identical data
        // (the idempotency promise: re-run changes no counts).
        mt_srand($n * 2_654_435_761 % PHP_INT_MAX);

        $isMale = ($n % 2) === 0;
        $first = $isMale
            ? self::MALE_NAMES[$n % count(self::MALE_NAMES)]
            : self::FEMALE_NAMES[$n % count(self::FEMALE_NAMES)];
        $surname = self::SURNAMES[intdiv($n, 7) % count(self::SURNAMES)];

        $available = count($years);
        $span = mt_rand(1, $available);
        $startIdx = mt_rand(0, $available - $span);
        // Keep standard within 1..10 across the whole span.
        $startStandard = mt_rand(1, max(1, 11 - $span));
        $division = self::DIVISIONS[$n % count(self::DIVISIONS)];

        $enrolPlan = [];
        for ($k = 0; $k < $span; $k++) {
            $enrolPlan[] = [
                'year' => $years[$startIdx + $k],
                'standard' => (string) ($startStandard + $k),
                'division' => $division,
                'is_first' => $k === 0,
            ];
        }

        $lastYearIdx = $startIdx + $span - 1;
        $status = $lastYearIdx === ($available - 1) ? 'active' : 'alumni';

        // Birth year roughly tracks the first standard.
        $birthYear = $years[$startIdx]->year_start - ($startStandard + 5);

        return [
            'first' => $first,
            'surname' => $surname,
            'gender' => $isMale ? 'male' : 'female',
            'dob' => sprintf('%04d-%02d-%02d', $birthYear, mt_rand(1, 12), mt_rand(1, 28)),
            'religion' => self::RELIGIONS[$n % count(self::RELIGIONS)],
            'category' => self::CATEGORIES[$n % count(self::CATEGORIES)],
            'blood_group' => self::BLOOD_GROUPS[$n % count(self::BLOOD_GROUPS)],
            'status' => $status,
            'enrolments' => $enrolPlan,
            'mobile' => '9'.str_pad((string) mt_rand(0, 999999999), 9, '0', STR_PAD_LEFT),
        ];
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    private function studentRow(int $schoolId, string $gr, array $plan, string $now): array
    {
        return [
            'school_id' => $schoolId,
            'gr_number' => $gr,
            'full_name' => "{$plan['first']} {$plan['surname']}",
            'first_name' => $plan['first'],
            'last_name' => $plan['surname'],
            'gender' => $plan['gender'],
            'date_of_birth' => $plan['dob'],
            'nationality' => 'Indian',
            'mother_tongue' => 'Marathi',
            'religion' => $plan['religion'],
            'category' => $plan['category'],
            'blood_group' => $plan['blood_group'],
            'status' => $plan['status'],
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<string,int>  $rollCursors
     * @param  list<array<string,mixed>>  $enrolments
     * @param  list<array<string,mixed>>  $guardians
     * @param  list<array<string,mixed>>  $contacts
     * @param  list<array<string,mixed>>  $addresses
     * @param  list<array<string,mixed>>  $medical
     * @param  list<array<string,mixed>>  $transport
     */
    private function buildChildren(
        DemoSeedConfig $config,
        int $schoolId,
        int $studentId,
        array $plan,
        string $now,
        array &$rollCursors,
        array &$enrolments,
        array &$guardians,
        array &$contacts,
        array &$addresses,
        array &$medical,
        array &$transport,
    ): void {
        // Deterministic per (stable) student id, so child rows reproduce on re-run.
        mt_srand($studentId * 40_503 % PHP_INT_MAX);

        $latestYear = null;
        foreach ($plan['enrolments'] as $e) {
            /** @var AcademicYear $year */
            $year = $e['year'];
            $latestYear = $year;
            $cursorKey = "{$year->id}|{$e['standard']}|{$e['division']}";
            $roll = ($rollCursors[$cursorKey] = ($rollCursors[$cursorKey] ?? 0) + 1);

            $enrolments[] = [
                'school_id' => $schoolId,
                'academic_year_id' => $year->id,
                'student_id' => $studentId,
                'standard_label' => $e['standard'],
                'division_label' => $e['division'],
                'roll_number' => $roll,
                'status' => 'enrolled',
                'is_new_admission' => $e['is_first'],
                'admitted_on' => sprintf('%04d-06-15', $year->year_start),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $guardians[] = $this->guardianRow($schoolId, $studentId, 'father', $plan, $now, true);
        $guardians[] = $this->guardianRow($schoolId, $studentId, 'mother', $plan, $now, false);

        $contacts[] = [
            'school_id' => $schoolId, 'student_id' => $studentId, 'type' => 'mobile',
            'value' => $plan['mobile'], 'label' => 'Father', 'is_primary' => true,
            'created_at' => $now, 'updated_at' => $now,
        ];

        $addresses[] = [
            'school_id' => $schoolId, 'student_id' => $studentId, 'type' => 'residential',
            'line1' => mt_rand(1, 999).', '.$plan['surname'].' Residency',
            'line2' => 'Sector '.mt_rand(1, 40),
            'city' => 'Pune', 'district' => 'Pune', 'state' => 'Maharashtra',
            'country' => 'India', 'pincode' => '41'.str_pad((string) mt_rand(0, 9999), 4, '0', STR_PAD_LEFT),
            'created_at' => $now, 'updated_at' => $now,
        ];

        if (mt_rand(1, 100) <= $config->medicalPercent) {
            $medical[] = [
                'school_id' => $schoolId, 'student_id' => $studentId,
                'height_cm' => mt_rand(100, 180), 'weight_kg' => mt_rand(18, 75),
                'blood_group' => $plan['blood_group'], 'is_disabled' => false,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }

        if ($latestYear !== null && mt_rand(1, 100) <= $config->transportPercent) {
            $transport[] = [
                'school_id' => $schoolId, 'academic_year_id' => $latestYear->id,
                'student_id' => $studentId, 'needs_transport' => true,
                'mode_of_transport' => 'School Bus', 'route' => 'Route '.mt_rand(1, 12),
                'bus_stop' => 'Stop '.mt_rand(1, 60), 'shift' => 'Morning',
                'distance_km' => mt_rand(1, 18), 'created_at' => $now, 'updated_at' => $now,
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    private function guardianRow(int $schoolId, int $studentId, string $relation, array $plan, string $now, bool $primary): array
    {
        $name = $relation === 'father'
            ? self::MALE_NAMES[$studentId % count(self::MALE_NAMES)].' '.$plan['surname']
            : self::FEMALE_NAMES[$studentId % count(self::FEMALE_NAMES)].' '.$plan['surname'];

        return [
            'school_id' => $schoolId,
            'student_id' => $studentId,
            'relation' => $relation,
            'name' => $name,
            'occupation' => $relation === 'father' ? 'Business' : 'Homemaker',
            'mobile' => $plan['mobile'],
            'annual_income' => mt_rand(2, 25) * 100000,
            'is_primary' => $primary,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /** @param list<int> $studentIds */
    private function clearChildren(array $studentIds): void
    {
        foreach (['student_enrolments', 'student_guardians', 'student_contacts',
            'student_addresses', 'student_medical', 'student_transport_assignments'] as $table) {
            DB::table($table)->whereIn('student_id', $studentIds)->delete();
        }
    }

    /**
     * @param  list<array<string,mixed>>  $rows
     */
    private function bulkInsert(string $table, array $rows, int $chunkSize): int
    {
        $inserted = 0;
        foreach (array_chunk($rows, $chunkSize) as $batch) {
            DB::table($table)->insert($batch);
            $inserted += count($batch);
        }

        return $inserted;
    }

    /**
     * @return list<AcademicYear>
     */
    private function ensureAcademicYears(DemoSeedConfig $config): array
    {
        $years = [];
        $hasCurrent = AcademicYear::query()->where('is_current', true)->exists();

        for ($i = 0; $i < $config->years; $i++) {
            $start = $config->baseYearStart + $i;
            $label = sprintf('%d-%02d', $start, ($start + 1) % 100);
            $isLatest = $i === ($config->years - 1);

            $year = AcademicYear::query()->updateOrCreate(
                ['label' => $label],
                [
                    'year_start' => $start,
                    'starts_on' => sprintf('%d-06-01', $start),
                    'ends_on' => sprintf('%d-04-30', $start + 1),
                    'is_visible' => true,
                    // Make the latest demo year current only if nothing else claims it.
                    'is_current' => $isLatest && ! $hasCurrent,
                ],
            );
            $years[] = $year;
        }

        return $years;
    }

    /**
     * @return list<School>
     */
    private function ensureSchools(DemoSeedConfig $config): array
    {
        $schools = [];
        for ($i = 1; $i <= $config->schools; $i++) {
            $code = sprintf('DEMO%02d', $i);
            $school = School::query()->updateOrCreate(
                ['code' => $code],
                [
                    'name' => "Demo School {$i}",
                    'code_prefix' => sprintf('DM%d', $i),
                    'email' => "demo{$i}@eschoolplus.test",
                    'is_active' => true,
                    'is_default' => $i === 1,
                ],
            );
            $schools[] = $school;
        }

        return $schools;
    }
}
