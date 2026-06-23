<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Support\Rbac\Permissions;
use App\Support\Rbac\Roles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seeds the platform role + permission baseline. Idempotent: re-running adds
 * nothing and removes nothing (firstOrCreate + syncPermissions to the declared
 * default grants).
 */
class RbacSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::transaction(function (): void {
            foreach (Permissions::all() as $permission) {
                Permission::findOrCreate($permission, 'web');
            }

            foreach (Roles::all() as $role) {
                Role::findOrCreate($role, 'web');
            }

            foreach (Permissions::defaultGrants() as $roleName => $permissions) {
                Role::findByName($roleName, 'web')->syncPermissions($permissions);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
