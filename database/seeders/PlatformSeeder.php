<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use App\Support\Rbac\Roles;
use App\Support\Tenancy\Models\AcademicYear;
use App\Support\Tenancy\Models\School;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeds the minimum operational baseline: a default school, the current
 * academic year (the single source of truth), and the super-admin who satisfies
 * the Slice 0 DoD "seeded super-admin logs in".
 *
 * Idempotent via updateOrCreate / firstOrCreate on natural keys. The super-admin
 * password comes from config/env, never hardcoded into source for real
 * environments (the local default is clearly a placeholder).
 */
class PlatformSeeder extends Seeder
{
    public function run(): void
    {
        $school = School::query()->updateOrCreate(
            ['code' => 'GIS01'],
            [
                'name' => 'Gurukul International School',
                'code_prefix' => 'GIS',
                'is_active' => true,
                'is_default' => true,
            ],
        );

        // Exactly one current year (the single source of truth).
        AcademicYear::query()->getQuery()->update(['is_current' => false]);
        AcademicYear::query()->updateOrCreate(
            ['label' => '2025-26'],
            [
                'year_start' => 2025,
                'starts_on' => '2025-06-01',
                'ends_on' => '2026-04-30',
                'is_current' => true,
                'is_visible' => true,
            ],
        );

        $email = config('platform.super_admin.email', 'superadmin@eschoolplus.test');
        $password = config('platform.super_admin.password', 'password');

        $superAdmin = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'school_id' => null, // super-admin spans all tenants
                'name' => 'Platform Super Admin',
                'username' => 'superadmin',
                'password' => Hash::make($password),
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        if (! $superAdmin->hasRole(Roles::SUPER_ADMIN)) {
            $superAdmin->assignRole(Roles::SUPER_ADMIN);
        }
    }
}
