<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Rbac\Permissions;
use App\Support\Rbac\Roles;
use App\Support\Tenancy\Models\School;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->school = School::factory()->create();
});

it('grants a super admin everything via the gate before-check', function () {
    $user = User::factory()->create();
    $user->assignRole(Roles::SUPER_ADMIN);

    expect($user->can('update', $this->school))->toBeTrue()
        ->and($user->can(Permissions::ETL_RUN))->toBeTrue(); // not explicitly granted, but super-admin
});

it('allows a school admin holding the permission', function () {
    $user = User::factory()->forSchool($this->school)->create();
    $user->assignRole(Roles::SCHOOL_ADMIN);

    expect($user->can('update', $this->school))->toBeTrue();
});

it('denies a role that lacks the permission (deny by default)', function () {
    $teacher = User::factory()->forSchool($this->school)->create();
    $teacher->assignRole(Roles::TEACHER);

    expect($teacher->can('update', $this->school))->toBeFalse()
        ->and($teacher->can(Permissions::USERS_MANAGE))->toBeFalse();
});

it('denies a user with no roles at all', function () {
    $nobody = User::factory()->forSchool($this->school)->create();

    expect($nobody->can('update', $this->school))->toBeFalse()
        ->and($nobody->can('viewAny', School::class))->toBeFalse();
});

it('denies an inactive user even when their role holds the permission', function () {
    $user = User::factory()->forSchool($this->school)->create(['is_active' => false]);
    $user->assignRole(Roles::SCHOOL_ADMIN);

    expect($user->can('update', $this->school))->toBeFalse();
});
