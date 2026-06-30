<?php

declare(strict_types=1);

namespace App\Domain\Identity\Etl\Console;

use App\Domain\Identity\Etl\StudentCredentialImporter;
use App\Domain\Identity\Etl\StudentCredentialLoader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Loads the hashed student/parent credentials (deferred Slice-1 security load,
 * now executable in Slice 2). The hashing logic ({@see StudentCredentialLoader})
 * was built and unit-tested in Slice 1; this command resolves each legacy
 * credential to its imported student and writes the hash with a forced
 * first-login reset (B.1#1). Dry-run first (HALT b): default writes nothing.
 *
 *   php artisan identity:load-student-credentials          # dry-run
 *   php artisan identity:load-student-credentials --live   # idempotent load
 */
final class LoadStudentCredentialsCommand extends Command
{
    protected $signature = 'identity:load-student-credentials
        {--connection=legacy}
        {--live : Execute the load (default is a dry-run that writes nothing)}';

    protected $description = 'Load hashed student/parent credentials (resolve → hash → force reset); dry-run by default';

    public function handle(StudentCredentialImporter $importer): int
    {
        if (! Schema::hasTable('students') || ! Schema::hasTable('student_credentials')) {
            $this->warn('Gated: the Slice 2 `students` / `student_credentials` tables do not exist yet.');

            return self::SUCCESS;
        }

        $dryRun = ! $this->option('live');
        $this->info($dryRun ? 'DRY-RUN — no writes.' : 'LIVE — loading hashed credentials.');

        $report = $importer->import((string) $this->option('connection'), $dryRun, fn (string $m) => $this->line($m));

        $this->newLine();
        $this->table(['Metric', 'Value'], [
            ['source rows', number_format($report['source_rows'])],
            ['loaded', number_format($report['loaded'])],
            ['quarantined', number_format($report['quarantined'])],
            ['accounted for', number_format($report['accounted_for'])],
            ['reconciles', $report['reconciles'] ? 'YES ✓' : 'NO ✗'],
        ]);
        foreach ($report['quarantine_by_reason'] as $code => $count) {
            $this->line(sprintf('  %-32s %s', $code, number_format($count)));
        }

        $stamp = now()->format('Ymd_His');
        Storage::put(
            sprintf('students/credentials-%s-%s.json', $dryRun ? 'dryrun' : 'live', $stamp),
            (string) json_encode($report, JSON_PRETTY_PRINT),
        );

        if (! $report['reconciles']) {
            $this->error('Reconciliation FAILED.');

            return self::FAILURE;
        }
        if ($dryRun) {
            $this->comment('Dry-run only. Re-run with --live to load.');
        }

        return self::SUCCESS;
    }
}
