<?php

declare(strict_types=1);

use App\Domain\Students\Etl\LegacyStudentImporter;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentEnrolment;
use App\Support\Etl\Models\QuarantineRecord;
use App\Support\Tenancy\Models\School;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/*
| Builds a controlled, deliberately-dirty `student_master` on the throwaway
| `legacy_fixture` schema (ADR-007) and imports it, proving the clean-path
| collapse, quarantine classification, cross-school split and reconciliation.
*/

function fixtureConn(): Connection
{
    return DB::connection('legacy_fixture');
}

function makeStudentMasterFixture(): void
{
    $schema = Schema::connection('legacy_fixture');
    $schema->dropIfExists('student_master');
    $schema->create('student_master', function (Blueprint $t) {
        $t->integer('numAutStudentID');
        $t->integer('numStudentID')->nullable();
        $t->integer('numGRNO')->nullable();
        $t->string('txtGRNO')->nullable();
        $t->integer('numSchoolCode')->nullable();
        $t->string('txtYear')->nullable();
        $t->string('txtStudentName')->nullable();
        $t->string('txtFullNAme')->nullable();
        $t->string('txtSurname')->nullable();
        $t->string('txtGender')->nullable();
        $t->string('dtDOB')->nullable();
        $t->string('txtBirthPlace')->nullable();
        $t->string('txtNationality')->nullable();
        $t->string('txtMotherTongue')->nullable();
        $t->string('txtReligion')->nullable();
        $t->string('txtCategory')->nullable();
        $t->string('txtCaste')->nullable();
        $t->string('txtBloodGroup')->nullable();
        $t->string('txtAadharCardNo')->nullable();
        $t->integer('numStandard')->nullable();
        $t->string('txtDivision')->nullable();
        $t->float('numRollNo')->nullable();
        $t->string('dtAdminDate')->nullable();
        $t->integer('blNewAdmsn')->nullable();
        $t->integer('blSchoolLeft')->nullable();
        $t->string('dtSchoolLeft')->nullable();
        $t->string('txtReason')->nullable();
        $t->string('txtAddress')->nullable();
        $t->string('txtFatherName')->nullable();
        $t->string('txtMotherName')->nullable();
        $t->string('txtFMobileNo')->nullable();
        $t->string('txtMMobileNo')->nullable();
        $t->string('txtFemailID')->nullable();
        $t->string('txtMemailID')->nullable();
        $t->string('txtFProfession')->nullable();
        $t->string('txtMProfession')->nullable();
        $t->integer('numAnnualIncome')->nullable();
        $t->string('txtFlatNo')->nullable();
        $t->string('txtBldgName')->nullable();
        $t->string('txtRoadName')->nullable();
        $t->string('txtArea')->nullable();
        $t->string('txtCity')->nullable();
        $t->string('txtpincode')->nullable();
        $t->string('txtTaluka')->nullable();
        $t->string('txtDistrict')->nullable();
        $t->string('txtState')->nullable();
        $t->float('numWeight')->nullable();
        $t->float('numHeight')->nullable();
        $t->integer('blDisabled')->nullable();
        $t->string('txtDisability')->nullable();
        $t->integer('blBusFacility')->nullable();
        $t->string('txtBusStop')->nullable();
        $t->string('txtBusNo')->nullable();
        $t->string('mode_of_transport')->nullable();
    });
}

/** @param array<string,mixed> $over */
function smRow(int $aut, array $over = []): array
{
    return array_merge([
        'numAutStudentID' => $aut,
        'numStudentID' => 0, 'numGRNO' => 0, 'txtGRNO' => null, 'numSchoolCode' => 1,
        'txtYear' => '201819', 'txtStudentName' => 'Test Student', 'txtFullNAme' => null,
        'txtGender' => 'M', 'dtDOB' => '2012-05-01', 'numStandard' => 5, 'txtDivision' => 'A',
        'numRollNo' => 1.0, 'blNewAdmsn' => 0, 'blSchoolLeft' => 0,
        'txtFatherName' => 'Father Name', 'txtMotherName' => 'Mother Name',
        'txtFMobileNo' => '9800000000', 'numHeight' => 120, 'numWeight' => 30,
        'txtCity' => 'Pune',
    ], $over);
}

beforeEach(function () {
    makeStudentMasterFixture();
    // Schools whose legacy_school_code matches the fixture's numSchoolCode.
    $this->schoolA = School::factory()->create(['legacy_school_code' => 1]);
    $this->schoolB = School::factory()->create(['legacy_school_code' => 2]);
    app(TenantContext::class)->spanAllTenants();

    fixtureConn()->table('student_master')->insert([
        // 1 clean student, GR 1001 in school 1, across 3 years → 1 identity + 3 enrolments.
        smRow(1, ['numStudentID' => 100, 'numGRNO' => 1001, 'txtYear' => '201819', 'numStandard' => 5, 'numRollNo' => 12]),
        smRow(2, ['numStudentID' => 100, 'numGRNO' => 1001, 'txtYear' => '201920', 'numStandard' => 6, 'numRollNo' => 9]),
        smRow(3, ['numStudentID' => 100, 'numGRNO' => 1001, 'txtYear' => '202021', 'numStandard' => 7, 'numRollNo' => 4, 'txtStudentName' => 'Renamed Latest']),
        // 2 another clean student in school 1.
        smRow(4, ['numStudentID' => 101, 'numGRNO' => 1002, 'txtYear' => '201920', 'numStandard' => 3]),
        // 3 cross-school: same numStudentID 100 also under school 2 with its own GR → SEPARATE identity.
        smRow(5, ['numStudentID' => 100, 'numGRNO' => 5001, 'numSchoolCode' => 2, 'txtYear' => '202021']),
        // 4 GR-less but identifiable → quarantine missing_gr_number (and cross-school tag: id 100 spans schools).
        smRow(6, ['numStudentID' => 100, 'numGRNO' => 0, 'numSchoolCode' => 1, 'txtYear' => '202122']),
        // 5 unresolved school (code 99) → quarantine unresolved_school.
        smRow(7, ['numStudentID' => 200, 'numGRNO' => 7000, 'numSchoolCode' => 99]),
        // 6 junk: nothing.
        smRow(8, ['numStudentID' => 0, 'numGRNO' => 0, 'numSchoolCode' => 0, 'txtYear' => '', 'txtStudentName' => '', 'txtFatherName' => null, 'txtMotherName' => null, 'txtFMobileNo' => null, 'numHeight' => 0, 'numWeight' => 0, 'txtCity' => null]),
    ]);
});

afterEach(function () {
    Schema::connection('legacy_fixture')->dropIfExists('student_master');
});

it('collapses per-year rows into one identity + N enrolments (clean path)', function () {
    app(LegacyStudentImporter::class)->import('legacy_fixture', dryRun: false);

    $student = Student::query()->where('school_id', $this->schoolA->id)->where('gr_number', '1001')->first();

    expect($student)->not->toBeNull()
        ->and($student->enrolments()->count())->toBe(3)                 // 3 years collapsed
        ->and($student->full_name)->toBe('Renamed Latest')             // latest year is canonical
        ->and($student->legacy_student_id)->toBe(100);

    // Each year present exactly once, with its own standard/roll.
    $byYear = $student->enrolments()->with('academicYear')->get()
        ->mapWithKeys(fn (StudentEnrolment $e) => [$e->academicYear->label => $e->standard_label]);
    expect($byYear->toArray())->toBe(['2018-19' => '5', '2019-20' => '6', '2020-21' => '7']);
});

it('splits a cross-school student into separate per-school identities (ADR-011)', function () {
    app(LegacyStudentImporter::class)->import('legacy_fixture', dryRun: false);

    $inA = Student::query()->where('school_id', $this->schoolA->id)->where('gr_number', '1001')->first();
    $inB = Student::query()->where('school_id', $this->schoolB->id)->where('gr_number', '5001')->first();

    expect($inA)->not->toBeNull()
        ->and($inB)->not->toBeNull()
        ->and($inA->id)->not->toBe($inB->id)
        ->and($inA->legacy_student_id)->toBe($inB->legacy_student_id); // same legacy id, different identities
});

it('quarantines dirty rows with the right reason codes (deny-direction)', function () {
    app(LegacyStudentImporter::class)->import('legacy_fixture', dryRun: false);

    $reasons = QuarantineRecord::query()
        ->where('run_key', LegacyStudentImporter::RUN_KEY)
        ->get()->groupBy('reason_code')->map->count();

    expect($reasons['missing_gr_number'] ?? 0)->toBe(1)
        ->and($reasons['unresolved_school'] ?? 0)->toBe(1)
        ->and($reasons['junk_empty_row'] ?? 0)->toBe(1);
});

it('reconciles every source row: imported + quarantined + junk = total', function () {
    $report = app(LegacyStudentImporter::class)->import('legacy_fixture', dryRun: false);

    expect($report->sourceRows)->toBe(8)
        ->and($report->rowsImported)->toBe(5)        // 3 (gr1001) + 1 (gr1002) + 1 (gr5001)
        ->and($report->rowsQuarantined)->toBe(2)     // missing_gr + unresolved_school
        ->and($report->rowsJunk)->toBe(1)            // junk
        ->and($report->studentsCreated)->toBe(3)     // 1001@A, 1002@A, 5001@B
        ->and($report->enrolmentsCreated)->toBe(5)
        ->and($report->reconciles())->toBeTrue()
        ->and($report->accountedFor())->toBe(8);

    // Cross-school informational tag on the GR-less row whose id spans schools.
    expect($report->quarantineTags['cross_school_ambiguous'] ?? 0)->toBeGreaterThan(0);
});

it('is idempotent — a second live import changes no counts', function () {
    app(LegacyStudentImporter::class)->import('legacy_fixture', dryRun: false);
    $first = ['students' => Student::query()->count(), 'enrol' => StudentEnrolment::query()->count(),
        'quarantine' => QuarantineRecord::query()->where('run_key', LegacyStudentImporter::RUN_KEY)->count()];

    app(LegacyStudentImporter::class)->import('legacy_fixture', dryRun: false);
    $second = ['students' => Student::query()->count(), 'enrol' => StudentEnrolment::query()->count(),
        'quarantine' => QuarantineRecord::query()->where('run_key', LegacyStudentImporter::RUN_KEY)->count()];

    expect($second)->toBe($first);
});

it('dry-run writes nothing but still reconciles', function () {
    $report = app(LegacyStudentImporter::class)->import('legacy_fixture', dryRun: true);

    expect($report->reconciles())->toBeTrue()
        ->and(Student::query()->count())->toBe(0)
        ->and(StudentEnrolment::query()->count())->toBe(0)
        ->and(QuarantineRecord::query()->where('run_key', LegacyStudentImporter::RUN_KEY)->count())->toBe(0);
});

it('enforces GR uniqueness across the imported cohort', function () {
    app(LegacyStudentImporter::class)->import('legacy_fixture', dryRun: false);

    $dupes = DB::table('students')
        ->select('school_id', 'gr_number', DB::raw('count(*) c'))
        ->groupBy('school_id', 'gr_number')->having('c', '>', 1)->count();

    expect($dupes)->toBe(0);
});
