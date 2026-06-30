<?php

declare(strict_types=1);

use App\Domain\Identity\Access\PermissionCatalogue;
use App\Domain\Identity\Access\ProductPermissionCatalogue;
use App\Support\Rbac\Permissions;
use Database\Seeders\RbacSeeder;
use Database\Seeders\Slice1AccessSeeder;
use Database\Seeders\Slice2AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

it('exposes the reviewed 253 product action permissions', function () {
    expect(ProductPermissionCatalogue::all())->toHaveCount(253);
});

it('names every product permission as <area>.<resource>.<action>', function () {
    foreach (ProductPermissionCatalogue::all() as $permission) {
        expect($permission)->toMatch('/^[a-z]+\.[a-z0-9\/_]+\.[a-z_]+$/');
    }
});

it('mints exactly create/update/delete (+ fulfill) — the product CRUD vocabulary', function () {
    $byAction = collect(ProductPermissionCatalogue::all())
        ->groupBy(fn (string $p): string => substr($p, (int) strrpos($p, '.') + 1))
        ->map->count()
        ->sortKeys()
        ->toArray();

    expect($byAction)->toBe([
        'create' => 84,
        'delete' => 84,
        'fulfill' => 1,
        'update' => 84,
    ]);
});

it('does not overlap the view-only Slice-1 catalogue (OQ-8 stays intact)', function () {
    $overlap = array_intersect(ProductPermissionCatalogue::all(), PermissionCatalogue::all());

    expect($overlap)->toBe([]);
});

describe('seeding', function () {
    uses(RefreshDatabase::class);

    it('mints the product vocabulary additively and idempotently, granting no role', function () {
        $this->seed(RbacSeeder::class);
        $this->seed(Slice1AccessSeeder::class);
        $this->seed(Slice2AccessSeeder::class);
        $this->seed(Slice2AccessSeeder::class); // re-run proves idempotency

        $expected = count(Permissions::all())
            + count(PermissionCatalogue::all())
            + count(ProductPermissionCatalogue::all());

        expect(Permission::count())->toBe($expected);

        // Product permissions are minted but bound to no role (clean defaults later).
        foreach (ProductPermissionCatalogue::all() as $permission) {
            expect(Permission::findByName($permission, 'web')->roles)->toHaveCount(0);
        }
    });
});
