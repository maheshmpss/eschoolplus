<?php

declare(strict_types=1);

use App\Domain\Identity\Access\DerivedRole;
use App\Domain\Identity\Access\RoleDerivation;
use App\Support\Rbac\Roles;

/*
| Pure-logic proof of the §4a role-derivation rules (OQ-1..OQ-7). No database —
| every branch is exercised against a synthetic legacy users row so the rules are
| pinned independently of the live data.
*/

beforeEach(function () {
    $this->derive = fn (array $row) => (new RoleDerivation)->derive($row);
});

function legacyUser(array $overrides = []): array
{
    return array_merge([
        'user_id' => 1,
        'user_type' => 'staff',
        'master_admin' => null,
        'location_admin' => null,
        'staff_designation' => null,
        'role_id' => null,
    ], $overrides);
}

it('maps (master=1, location=1) to School Admin — never auto Super Admin (OQ-2)', function () {
    $result = ($this->derive)(legacyUser(['user_type' => 'internal', 'master_admin' => 1, 'location_admin' => 1]));

    expect($result->role)->toBe(Roles::SCHOOL_ADMIN)
        ->and($result->status)->toBe(DerivedRole::STATUS_ASSIGNED);
});

it('maps (master=1, location=0) to School Admin by default (OQ-2)', function () {
    $result = ($this->derive)(legacyUser(['user_type' => 'internal', 'master_admin' => 1, 'location_admin' => 0]));

    expect($result->role)->toBe(Roles::SCHOOL_ADMIN);
});

it('never derives Super Admin from flags', function () {
    foreach ([[1, 1], [1, 0], [0, 1]] as [$m, $l]) {
        $result = ($this->derive)(legacyUser(['user_type' => 'internal', 'master_admin' => $m, 'location_admin' => $l]));
        expect($result->role)->not->toBe(Roles::SUPER_ADMIN);
    }
});

it('maps ecomm to Store Manager even when master_admin is set (OQ-6)', function () {
    $result = ($this->derive)(legacyUser(['user_type' => 'ecomm', 'master_admin' => 1, 'location_admin' => 1]));

    expect($result->role)->toBe(Roles::STORE_MANAGER)
        ->and($result->status)->toBe(DerivedRole::STATUS_ASSIGNED);
});

it('maps teaching designations to Teacher', function () {
    foreach (['CLASS TEACHER', 'TEACHER', 'ASST. TEACHER', 'class teacher'] as $designation) {
        $result = ($this->derive)(legacyUser(['user_type' => 'staff', 'staff_designation' => $designation]));
        expect($result->role)->toBe(Roles::TEACHER);
    }
});

it('maps CO-ORDINATOR to Academic Coordinator (OQ-4)', function () {
    $result = ($this->derive)(legacyUser(['user_type' => 'staff', 'staff_designation' => 'CO-ORDINATOR']));

    expect($result->role)->toBe(Roles::ACADEMIC_COORDINATOR)
        ->and($result->status)->toBe(DerivedRole::STATUS_ASSIGNED);
});

it('flags clerical designations onto a constrained Staff role (OQ-4)', function () {
    $result = ($this->derive)(legacyUser(['user_type' => 'internal', 'staff_designation' => 'JUNIOR CLERK']));

    expect($result->role)->toBe(Roles::STAFF)
        ->and($result->status)->toBe(DerivedRole::STATUS_FLAGGED);
});

it('quarantines blank-designation staff onto a no-permission Staff role (OQ-4)', function () {
    $result = ($this->derive)(legacyUser(['user_type' => 'staff', 'staff_designation' => '']));

    expect($result->role)->toBe(Roles::STAFF)
        ->and($result->status)->toBe(DerivedRole::STATUS_QUARANTINED);
});

it('quarantines a user with no classifying signal and assigns no role (OQ-7)', function () {
    $result = ($this->derive)(legacyUser(['user_type' => null, 'master_admin' => 0, 'location_admin' => 0]));

    expect($result->role)->toBeNull()
        ->and($result->status)->toBe(DerivedRole::STATUS_QUARANTINED);
});

it('carries legacy role_id through as a trace note without using it to pick a role (OQ-1)', function () {
    $result = ($this->derive)(legacyUser([
        'user_type' => 'internal', 'master_admin' => 1, 'location_admin' => 1, 'role_id' => 8,
    ]));

    expect($result->role)->toBe(Roles::SCHOOL_ADMIN)
        ->and($result->legacyRoleId)->toBe(8)
        ->and($result->reason)->toContain('role_id=8');
});
