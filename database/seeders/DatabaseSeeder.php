<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the platform baseline. Every seeder here is idempotent and safe to
     * re-run (Slice 0 DoD / B.8 "idempotent seeders").
     */
    public function run(): void
    {
        $this->call([
            RbacSeeder::class,
            Slice1AccessSeeder::class,
            Slice2AccessSeeder::class,
            PlatformSeeder::class,
        ]);
    }
}
