<?php

declare(strict_types=1);

namespace App\Domain\Students\Demo\Console;

use App\Domain\Students\Demo\DemoDataGenerator;
use App\Domain\Students\Demo\DemoSeedConfig;
use Illuminate\Console\Command;

/**
 * Populates a tenant to realistic, production-scale student volumes (ADR-012).
 * Idempotent and parameterised — re-running with the same options changes no
 * counts. This is the dataset the PRODUCT_PRINCIPLES speed targets are measured
 * against, not a 3-row demo.
 *
 *   php artisan students:seed-demo --schools=2 --students=5000 --years=5
 */
final class SeedDemoStudentsCommand extends Command
{
    protected $signature = 'students:seed-demo
        {--schools=2 : Number of demo schools (tenants) to populate}
        {--students=5000 : Students per school}
        {--years=5 : Academic years of enrolment history}
        {--base-year=2022 : Calendar start year of the earliest academic year}
        {--chunk=2000 : Insert chunk size}';

    protected $description = 'Seed production-scale synthetic students/enrolments/guardians for demo + performance testing';

    public function handle(DemoDataGenerator $generator): int
    {
        $config = new DemoSeedConfig(
            schools: (int) $this->option('schools'),
            studentsPerSchool: (int) $this->option('students'),
            years: max(1, (int) $this->option('years')),
            baseYearStart: (int) $this->option('base-year'),
            chunkSize: max(100, (int) $this->option('chunk')),
        );

        $this->info(sprintf(
            'Seeding %d schools × %d students × %d years (%d students total) …',
            $config->schools,
            $config->studentsPerSchool,
            $config->years,
            $config->totalStudents(),
        ));

        $start = microtime(true);
        $summary = $generator->generate($config, fn (string $m) => $this->line($m));
        $elapsed = round(microtime(true) - $start, 1);

        $this->newLine();
        $this->table(
            ['Entity', 'Rows'],
            collect($summary)->map(fn ($v, $k) => [$k, number_format((int) $v)])->values()->all(),
        );
        $this->info("Done in {$elapsed}s. Idempotent — re-run is safe.");

        return self::SUCCESS;
    }
}
