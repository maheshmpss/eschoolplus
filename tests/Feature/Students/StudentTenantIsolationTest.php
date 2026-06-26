<?php

declare(strict_types=1);

use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentAddress;
use App\Domain\Students\Models\StudentContact;
use App\Domain\Students\Models\StudentCredential;
use App\Domain\Students\Models\StudentDocument;
use App\Domain\Students\Models\StudentEnrolment;
use App\Domain\Students\Models\StudentFieldPermission;
use App\Domain\Students\Models\StudentGuardian;
use App\Domain\Students\Models\StudentMedical;
use App\Domain\Students\Models\StudentTransportAssignment;
use App\Models\User;
use App\Support\Tenancy\Models\AcademicYear;
use App\Support\Tenancy\Models\School;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->schoolA = School::factory()->create();
    $this->schoolB = School::factory()->create();
    $this->year = AcademicYear::factory()->current()->create();
    $this->context = app(TenantContext::class);
});

/**
 * Create one row of $model in each school, then assert that querying under
 * school A's context returns exactly that school's row — proving the tenant
 * global scope isolates every new Slice 2 table (PRODUCT_PRINCIPLES §4).
 */
function assertIsolated(string $model, Closure $make): void
{
    /** @var TenantContext $ctx */
    $ctx = app(TenantContext::class);
    $schoolA = test()->schoolA;
    $schoolB = test()->schoolB;

    $ctx->spanAllTenants();
    $make($schoolA);
    $make($schoolB);

    $ctx->forSchool($schoolA);
    $rows = $model::query()->get();

    expect($rows)->toHaveCount(1)
        ->and($rows->first()->school_id)->toBe($schoolA->id);

    // And spanning all tenants sees both (super-admin escape hatch).
    $ctx->spanAllTenants();
    expect($model::query()->count())->toBe(2);
}

it('isolates students by tenant', function () {
    assertIsolated(Student::class, fn (School $s) => Student::factory()->create(['school_id' => $s->id]));
});

it('isolates enrolments by tenant', function () {
    assertIsolated(StudentEnrolment::class, function (School $s) {
        $student = Student::factory()->create(['school_id' => $s->id]);
        StudentEnrolment::factory()->create([
            'school_id' => $s->id, 'student_id' => $student->id,
            'academic_year_id' => test()->year->id,
        ]);
    });
});

it('isolates guardians by tenant', function () {
    assertIsolated(StudentGuardian::class, function (School $s) {
        $student = Student::factory()->create(['school_id' => $s->id]);
        StudentGuardian::factory()->create(['school_id' => $s->id, 'student_id' => $student->id]);
    });
});

it('isolates contacts by tenant', function () {
    assertIsolated(StudentContact::class, function (School $s) {
        $student = Student::factory()->create(['school_id' => $s->id]);
        StudentContact::factory()->create(['school_id' => $s->id, 'student_id' => $student->id]);
    });
});

it('isolates addresses by tenant', function () {
    assertIsolated(StudentAddress::class, function (School $s) {
        $student = Student::factory()->create(['school_id' => $s->id]);
        StudentAddress::factory()->create(['school_id' => $s->id, 'student_id' => $student->id]);
    });
});

it('isolates documents by tenant', function () {
    assertIsolated(StudentDocument::class, function (School $s) {
        $student = Student::factory()->create(['school_id' => $s->id]);
        StudentDocument::factory()->create(['school_id' => $s->id, 'student_id' => $student->id]);
    });
});

it('isolates medical by tenant', function () {
    assertIsolated(StudentMedical::class, function (School $s) {
        $student = Student::factory()->create(['school_id' => $s->id]);
        StudentMedical::factory()->create(['school_id' => $s->id, 'student_id' => $student->id]);
    });
});

it('isolates transport assignments by tenant', function () {
    assertIsolated(StudentTransportAssignment::class, function (School $s) {
        $student = Student::factory()->create(['school_id' => $s->id]);
        StudentTransportAssignment::factory()->create([
            'school_id' => $s->id, 'student_id' => $student->id,
            'academic_year_id' => test()->year->id,
        ]);
    });
});

it('isolates credentials by tenant', function () {
    assertIsolated(StudentCredential::class, function (School $s) {
        $student = Student::factory()->create(['school_id' => $s->id]);
        StudentCredential::query()->create([
            'school_id' => $s->id, 'student_id' => $student->id,
            'username' => 'u'.$student->id, 'password' => Hash::make('x'),
            'must_reset' => true,
        ]);
    });
});

it('isolates field permissions by tenant', function () {
    assertIsolated(StudentFieldPermission::class, function (School $s) {
        $user = User::factory()->create(['school_id' => $s->id]);
        StudentFieldPermission::query()->create([
            'school_id' => $s->id, 'user_id' => $user->id,
            'academic_year_id' => test()->year->id,
            'fields_allowed_to_view' => ['full_name'],
            'fields_allowed_to_edit' => [],
        ]);
    });
});
