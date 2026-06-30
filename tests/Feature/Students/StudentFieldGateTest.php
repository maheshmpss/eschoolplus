<?php

declare(strict_types=1);

use App\Domain\Students\Access\StudentFieldGate;
use App\Domain\Students\Models\StudentFieldPermission;
use App\Models\User;
use App\Support\Tenancy\Models\AcademicYear;
use App\Support\Tenancy\Models\School;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = School::factory()->create();
    $this->year = AcademicYear::factory()->current()->create();
    app(TenantContext::class)->forSchool($this->school)->withAcademicYear($this->year);
    $this->gate = app(StudentFieldGate::class);
    $this->user = User::factory()->forSchool($this->school)->create();
});

it('defaults to no field restriction when the user has no row (legacy default)', function () {
    $perms = $this->gate->permissionsFor($this->user, $this->year);

    expect($perms['restricted'])->toBeFalse()
        ->and($this->gate->canEdit($this->user, 'full_name', $this->year))->toBeTrue()
        ->and($this->gate->canView($this->user, 'date_of_birth', $this->year))->toBeTrue();
});

it('restricts to exactly the listed fields when a row exists', function () {
    StudentFieldPermission::query()->create([
        'school_id' => $this->school->id,
        'user_id' => $this->user->id,
        'academic_year_id' => $this->year->id,
        'fields_allowed_to_view' => ['full_name', 'gr_number', 'date_of_birth'],
        'fields_allowed_to_edit' => ['full_name'],
    ]);

    expect($this->gate->canView($this->user, 'full_name', $this->year))->toBeTrue()
        ->and($this->gate->canView($this->user, 'aadhaar_number', $this->year))->toBeFalse()
        ->and($this->gate->canEdit($this->user, 'full_name', $this->year))->toBeTrue()
        ->and($this->gate->canEdit($this->user, 'date_of_birth', $this->year))->toBeFalse();
});

it('ignores fields outside the governable allow-list', function () {
    StudentFieldPermission::query()->create([
        'school_id' => $this->school->id,
        'user_id' => $this->user->id,
        'academic_year_id' => $this->year->id,
        'fields_allowed_to_view' => ['full_name', 'password', 'legacy_student_id'],
        'fields_allowed_to_edit' => ['school_id'],
    ]);

    $perms = $this->gate->permissionsFor($this->user, $this->year);

    expect($perms['view'])->toBe(['full_name'])      // password/legacy stripped
        ->and($perms['edit'])->toBe([]);             // school_id never governable
});

it('filters an intended change-set down to editable fields, reporting the rest', function () {
    StudentFieldPermission::query()->create([
        'school_id' => $this->school->id,
        'user_id' => $this->user->id,
        'academic_year_id' => $this->year->id,
        'fields_allowed_to_view' => StudentFieldGate::GOVERNABLE_FIELDS,
        'fields_allowed_to_edit' => ['full_name', 'blood_group'],
    ]);

    $result = $this->gate->filterEditable($this->user, [
        'full_name' => 'New Name',
        'blood_group' => 'O+',
        'date_of_birth' => '2015-01-01',
    ], $this->year);

    expect($result['allowed'])->toBe(['full_name' => 'New Name', 'blood_group' => 'O+'])
        ->and($result['denied'])->toBe(['date_of_birth']);
});
