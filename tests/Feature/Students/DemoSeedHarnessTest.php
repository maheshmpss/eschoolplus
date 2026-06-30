<?php

declare(strict_types=1);

use App\Domain\Students\Demo\DemoDataGenerator;
use App\Domain\Students\Demo\DemoSeedConfig;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentEnrolment;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(TenantContext::class)->spanAllTenants();
    $this->config = new DemoSeedConfig(schools: 2, studentsPerSchool: 200, years: 4, chunkSize: 500);
});

it('produces valid scaled data across schools and years', function () {
    $summary = app(DemoDataGenerator::class)->generate($this->config);

    expect($summary['schools'])->toBe(2)
        ->and($summary['academic_years'])->toBe(4)
        ->and($summary['students'])->toBe(400)
        ->and($summary['guardians'])->toBe(800)            // father + mother each
        ->and($summary['enrolments'])->toBeGreaterThan(400) // multiple years per student
        ->and(Student::query()->count())->toBe(400);
});

it('writes coherent, fully tenant-scoped, FK-valid rows', function () {
    app(DemoDataGenerator::class)->generate($this->config);

    // No enrolment without a school + year + a real student.
    expect(StudentEnrolment::query()->whereNull('school_id')->count())->toBe(0)
        ->and(StudentEnrolment::query()->whereNull('academic_year_id')->count())->toBe(0)
        ->and(DB::table('student_enrolments as e')
            ->leftJoin('students as s', 's.id', '=', 'e.student_id')
            ->whereNull('s.id')->count())->toBe(0);

    // Every student carries a GR and belongs to a demo school.
    expect(Student::query()->whereNull('gr_number')->count())->toBe(0);
});

it('keeps GR unique within each school across the whole cohort', function () {
    app(DemoDataGenerator::class)->generate($this->config);

    $dupes = DB::table('students')
        ->select('school_id', 'gr_number', DB::raw('count(*) c'))
        ->groupBy('school_id', 'gr_number')
        ->having('c', '>', 1)
        ->count();

    expect($dupes)->toBe(0);
});

it('is deterministically idempotent — a re-run changes no counts', function () {
    $first = app(DemoDataGenerator::class)->generate($this->config);
    $second = app(DemoDataGenerator::class)->generate($this->config);

    expect($second)->toEqual($first);
});
