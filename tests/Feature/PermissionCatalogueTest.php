<?php

declare(strict_types=1);

use App\Domain\Identity\Access\PermissionCatalogue;
use App\Domain\Identity\Access\RolePermissionMap;
use App\Support\Rbac\Permissions;
use App\Support\Rbac\Roles;
use Database\Seeders\RbacSeeder;
use Database\Seeders\Slice1AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('exposes the reviewed catalogue vocabulary', function () {
    expect(PermissionCatalogue::submenus())->toHaveCount(118)
        ->and(PermissionCatalogue::all())->toHaveCount(193)
        ->and(PermissionCatalogue::areas())->toContain('fees', 'students', 'exams', 'ecomm');
});

it('names every permission as <area>.<resource>.<action>', function () {
    foreach (PermissionCatalogue::all() as $permission) {
        expect($permission)->toMatch('/^[a-z]+\.[a-z0-9\/_]+\.[a-z_]+$/');
    }
});

it('mints view plus explicit actions only — no speculative CRUD (OQ-8)', function () {
    $actions = collect(PermissionCatalogue::all())
        ->map(fn (string $p): string => substr($p, (int) strrpos($p, '.') + 1))
        ->unique()->values();

    expect($actions)->toContain('view', 'export', 'print', 'pay', 'refund')
        ->and($actions)->not->toContain('create')
        ->and($actions)->not->toContain('update')
        ->and($actions)->not->toContain('delete');
});

it('grants no role a permission outside the catalogue (no dangling grants)', function () {
    $catalogue = array_flip(PermissionCatalogue::all());
    $dangling = [];

    foreach (RolePermissionMap::grants() as $role => $permissions) {
        foreach ($permissions as $permission) {
            if (! isset($catalogue[$permission])) {
                $dangling[] = "{$role} → {$permission}";
            }
        }
    }

    expect($dangling)->toBe([]);
});

it('gives School Admin the full domain surface and keeps Accounts/Admission empty (OQ-5)', function () {
    $grants = RolePermissionMap::grants();

    expect($grants[Roles::SCHOOL_ADMIN])->toEqualCanonicalizing(PermissionCatalogue::all())
        ->and($grants[Roles::ACCOUNTS_CASHIER])->toBe([])
        ->and($grants[Roles::ADMISSION_CLERK])->toBe([])
        ->and($grants[Roles::STAFF])->toBe([])
        ->and($grants[Roles::EXTERNAL_USER])->toBe([]);
});

describe('seeding', function () {
    uses(RefreshDatabase::class);

    it('seeds the vocabulary + role grants idempotently', function () {
        $this->seed(RbacSeeder::class);
        $this->seed(Slice1AccessSeeder::class);
        $this->seed(Slice1AccessSeeder::class); // re-run proves idempotency

        expect(Role::where('name', Roles::EXTERNAL_USER)->exists())->toBeTrue()
            ->and(Role::where('name', Roles::STAFF)->exists())->toBeTrue()
            ->and(Permission::count())->toBe(count(PermissionCatalogue::all()) + count(Permissions::all()));

        $schoolAdmin = Role::findByName(Roles::SCHOOL_ADMIN, 'web');
        expect($schoolAdmin->hasPermissionTo('fees.fees.pay'))->toBeTrue()
            ->and($schoolAdmin->hasPermissionTo('platform.users.manage'))->toBeTrue(); // platform grant preserved

        // Constrained / deferred roles hold no domain permissions.
        expect(Role::findByName(Roles::STAFF, 'web')->permissions)->toHaveCount(0)
            ->and(Role::findByName(Roles::EXTERNAL_USER, 'web')->permissions)->toHaveCount(0);
    });
});
