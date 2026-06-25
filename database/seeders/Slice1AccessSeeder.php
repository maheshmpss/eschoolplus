<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Identity\Access\PermissionCatalogue;
use App\Domain\Identity\Access\RolePermissionMap;
use App\Support\Rbac\Roles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seeds the Slice 1 domain permission vocabulary (from the reviewed catalogue)
 * and grants it to the roles per the role→permission map. Layered ADDITIVELY on
 * top of the platform baseline from {@see RbacSeeder} — it uses givePermissionTo
 * (not syncPermissions) so it never clears the platform grants a role already
 * holds. Idempotent and safe to re-run (B.8).
 *
 * This wires the *model* (vocabulary + role grants). It does NOT assign roles to
 * migrated users — that grant load waits for the dry-run reconciliation HALT.
 */
class Slice1AccessSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::transaction(function (): void {
            foreach (PermissionCatalogue::all() as $permission) {
                Permission::findOrCreate($permission, 'web');
            }

            // Ensure the Slice 1 roles exist (also covered by RbacSeeder::all()).
            foreach (Roles::all() as $role) {
                Role::findOrCreate($role, 'web');
            }

            foreach (RolePermissionMap::grants() as $roleName => $permissions) {
                if ($permissions === []) {
                    continue;
                }

                Role::findByName($roleName, 'web')->givePermissionTo($permissions);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
