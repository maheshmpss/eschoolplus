<?php

declare(strict_types=1);

namespace App\Domain\Students\Etl\Console;

use App\Domain\Students\Etl\LegacyStudentImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Imports legacy students into the Slice 2 schema (ADR-013). Dry-run first
 * (HALT b): the default prints + writes the reconciliation report and writes
 * NOTHING to the database. Pass `--live` to execute the idempotent load after the
 * dry-run diff is reviewed.
 *
 *   php artisan students:import-legacy            # dry-run (safe)
 *   php artisan students:import-legacy --live     # idempotent load
 */
final class ImportLegacyStudentsCommand extends Command
{
    protected $signature = 'students:import-legacy
        {--connection=legacy : Read-only legacy source connection}
        {--live : Execute the load (default is a dry-run that writes nothing)}';

    protected $description = 'Import legacy student_master → students + enrolments (collapse + quarantine + reconcile)';

    public function handle(LegacyStudentImporter $importer): int
    {
        $dryRun = ! $this->option('live');
        $connection = (string) $this->option('connection');

        $this->info($dryRun
            ? 'DRY-RUN — no writes. Producing reconciliation report.'
            : 'LIVE — idempotent load into students + enrolments.');

        $report = $importer->import($connection, $dryRun, fn (string $m) => $this->line($m));

        $this->newLine();
        $this->table(['Metric', 'Value'], [
            ['source rows', number_format($report->sourceRows)],
            ['rows imported', number_format($report->rowsImported)],
            ['rows quarantined', number_format($report->rowsQuarantined)],
            ['rows junk-excluded', number_format($report->rowsJunk)],
            ['accounted for', number_format($report->accountedFor())],
            ['reconciles (= source)', $report->reconciles() ? 'YES ✓' : 'NO ✗'],
            ['students created', number_format($report->studentsCreated)],
            ['enrolments created', number_format($report->enrolmentsCreated)],
            ['guardians', number_format($report->guardiansCreated)],
            ['addresses', number_format($report->addressesCreated)],
            ['medical', number_format($report->medicalCreated)],
            ['transport', number_format($report->transportCreated)],
        ]);

        if ($report->quarantineByReason !== []) {
            $this->newLine();
            $this->line('Quarantine by reason:');
            foreach ($report->quarantineByReason as $code => $count) {
                $this->line(sprintf('  %-22s %s', $code, number_format($count)));
            }
        }
        if ($report->quarantineTags !== []) {
            $this->line('Informational tags:');
            foreach ($report->quarantineTags as $tag => $count) {
                $this->line(sprintf('  %-22s %s', $tag, number_format($count)));
            }
        }

        $stamp = now()->format('Ymd_His');
        $path = sprintf('students/import-%s-%s.json', $dryRun ? 'dryrun' : 'live', $stamp);
        Storage::put($path, (string) json_encode($report->toArray(), JSON_PRETTY_PRINT));
        $this->newLine();
        $this->info("Report written: storage/app/{$path}");

        if (! $report->reconciles()) {
            $this->error('Reconciliation FAILED — source rows not fully accounted for.');

            return self::FAILURE;
        }

        if ($dryRun) {
            $this->comment('Dry-run only. Review the diff, then re-run with --live to load (HALT b).');
        }

        return self::SUCCESS;
    }
}
