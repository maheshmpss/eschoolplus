<?php

declare(strict_types=1);

use App\Domain\Students\Models\Student;
use App\Models\User;
use App\Support\Rbac\Roles;
use App\Support\Tenancy\Models\School;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RbacSeeder;
use Database\Seeders\Slice1AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed(Slice1AccessSeeder::class);
    $this->school = School::factory()->create();
    app(TenantContext::class)->forSchool($this->school);
    $this->student = Student::factory()->create(['school_id' => $this->school->id]);
});

it('lets a school admin view, update, transfer, print and export students', function () {
    $admin = User::factory()->forSchool($this->school)->create();
    $admin->assignRole(Roles::SCHOOL_ADMIN);

    expect($admin->can('view', $this->student))->toBeTrue()
        ->and($admin->can('update', $this->student))->toBeTrue()
        ->and($admin->can('transfer', $this->student))->toBeTrue()
        ->and($admin->can('print', $this->student))->toBeTrue()
        ->and($admin->can('export', Student::class))->toBeTrue();
});

it('lets a teacher view/transfer but NOT bulk-edit (deny by default)', function () {
    $teacher = User::factory()->forSchool($this->school)->create();
    $teacher->assignRole(Roles::TEACHER);

    expect($teacher->can('view', $this->student))->toBeTrue()
        ->and($teacher->can('transfer', $this->student))->toBeTrue()
        ->and($teacher->can('update', $this->student))->toBeFalse(); // lacks students.grno.edit
});

it('grants a super admin everything via the gate before-check', function () {
    $super = User::factory()->create();
    $super->assignRole(Roles::SUPER_ADMIN);

    expect($super->can('update', $this->student))->toBeTrue()
        ->and($super->can('export', Student::class))->toBeTrue();
});

it('denies a user with no role and an inactive privileged user', function () {
    $nobody = User::factory()->forSchool($this->school)->create();

    $inactive = User::factory()->forSchool($this->school)->create(['is_active' => false]);
    $inactive->assignRole(Roles::SCHOOL_ADMIN);

    expect($nobody->can('view', $this->student))->toBeFalse()
        ->and($inactive->can('view', $this->student))->toBeFalse();
});
