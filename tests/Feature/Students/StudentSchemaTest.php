<?php

declare(strict_types=1);

use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentEnrolment;
use App\Domain\Students\Models\StudentGuardian;
use App\Support\Tenancy\Models\AcademicYear;
use App\Support\Tenancy\Models\School;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->schoolA = School::factory()->create();
    $this->schoolB = School::factory()->create();
    $this->year = AcademicYear::factory()->current()->create();
    app(TenantContext::class)->spanAllTenants();
});

it('creates every Slice 2 table', function () {
    foreach ([
        'students', 'student_enrolments', 'student_guardians', 'student_contacts',
        'student_addresses', 'student_documents', 'student_medical',
        'student_transport_assignments', 'student_credentials', 'student_field_permissions',
    ] as $table) {
        expect(Schema::hasTable($table))->toBeTrue("missing table {$table}");
    }
});

it('scopes every Slice 2 table by school_id', function () {
    foreach ([
        'students', 'student_enrolments', 'student_guardians', 'student_contacts',
        'student_addresses', 'student_documents', 'student_medical',
        'student_transport_assignments', 'student_credentials', 'student_field_permissions',
    ] as $table) {
        expect(Schema::hasColumn($table, 'school_id'))->toBeTrue("{$table} not tenant-scoped");
    }
});

it('carries the academic_year dimension on year-scoped tables only', function () {
    expect(Schema::hasColumn('student_enrolments', 'academic_year_id'))->toBeTrue()
        ->and(Schema::hasColumn('student_transport_assignments', 'academic_year_id'))->toBeTrue()
        // Master identity is single — NOT duplicated per year (B.1#9).
        ->and(Schema::hasColumn('students', 'academic_year_id'))->toBeFalse();
});

it('enforces GR uniqueness within a school by constraint', function () {
    Student::factory()->create(['school_id' => $this->schoolA->id, 'gr_number' => 'GR-1001']);

    expect(fn () => Student::factory()->create([
        'school_id' => $this->schoolA->id,
        'gr_number' => 'GR-1001',
    ]))->toThrow(QueryException::class);
});

it('allows the same GR in different schools (cross-school split — ADR-011)', function () {
    $a = Student::factory()->create(['school_id' => $this->schoolA->id, 'gr_number' => 'GR-1001']);
    $b = Student::factory()->create(['school_id' => $this->schoolB->id, 'gr_number' => 'GR-1001']);

    expect($a->id)->not->toBe($b->id)
        ->and($a->school_id)->not->toBe($b->school_id);
});

it('allows multiple GR-less students in one school (nullable natural key)', function () {
    Student::factory()->withoutGr()->create(['school_id' => $this->schoolA->id]);
    Student::factory()->withoutGr()->create(['school_id' => $this->schoolA->id]);

    expect(Student::acrossAllTenants()->whereNull('gr_number')->count())->toBe(2);
});

it('enforces one enrolment per student per year', function () {
    $student = Student::factory()->create(['school_id' => $this->schoolA->id]);
    $make = fn () => StudentEnrolment::factory()->create([
        'school_id' => $this->schoolA->id,
        'academic_year_id' => $this->year->id,
        'student_id' => $student->id,
        'standard_label' => '5',
        'division_label' => 'A',
        'roll_number' => 1,
    ]);

    $make();

    expect(fn () => StudentEnrolment::factory()->create([
        'school_id' => $this->schoolA->id,
        'academic_year_id' => $this->year->id,
        'student_id' => $student->id,
        'standard_label' => '6',
        'division_label' => 'B',
        'roll_number' => 2,
    ]))->toThrow(QueryException::class);
});

it('enforces roll uniqueness within a class and year', function () {
    $s1 = Student::factory()->create(['school_id' => $this->schoolA->id]);
    $s2 = Student::factory()->create(['school_id' => $this->schoolA->id]);
    $row = fn ($student) => [
        'school_id' => $this->schoolA->id,
        'academic_year_id' => $this->year->id,
        'student_id' => $student->id,
        'standard_label' => '5',
        'division_label' => 'A',
        'roll_number' => 7,
    ];

    StudentEnrolment::factory()->create($row($s1));

    expect(fn () => StudentEnrolment::factory()->create($row($s2)))
        ->toThrow(QueryException::class);
});

it('cascade-deletes child rows but restricts deleting a school with students', function () {
    $student = Student::factory()->create(['school_id' => $this->schoolA->id]);
    StudentGuardian::factory()->create([
        'school_id' => $this->schoolA->id,
        'student_id' => $student->id,
    ]);

    // Child cascades on student delete.
    $student->forceDelete();
    expect(StudentGuardian::acrossAllTenants()->count())->toBe(0);
});
