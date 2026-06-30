<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Identity\Access\ProductPermissionCatalogue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Mints the Slice 2 PRODUCT action-permission vocabulary (create/update/delete +
 * e-comm fulfill) from the reviewed {@see ProductPermissionCatalogue}. Layered
 * ADDITIVELY on top of the Slice-1 view-only catalogue (ADR-014, Path B): it only
 * `findOrCreate`s the permission rows — it grants them to NO role and to NO user.
 *
 * Deliberately does NOT replay the legacy per-user `externaluser_master` grants:
 * external users (parents/students) receive clean role-based defaults designed in
 * the product, never a per-user legacy grant replay. Idempotent and safe to
 * re-run (B.8) — re-running creates nothing new and removes nothing.
 */
class Slice2AccessSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::transaction(function (): void {
            foreach (ProductPermissionCatalogue::all() as $permission) {
                Permission::findOrCreate($permission, 'web');
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
