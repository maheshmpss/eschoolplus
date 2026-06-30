<?php

declare(strict_types=1);

namespace App\Domain\Identity\Access\Console;

use App\Domain\Identity\Access\ExternalGrantAnalyzer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Read-only analysis of the deferred `externaluser_master` grant load. Writes
 * nothing — it produces the privilege-expansion proposal (which NEW permissions
 * a load would mint) for review before any grant is wired (halt-point 1).
 *
 *   php artisan identity:analyze-external-grants
 */
final class AnalyzeExternalGrantsCommand extends Command
{
    protected $signature = 'identity:analyze-external-grants {--connection=legacy}';

    protected $description = 'Analyse externaluser_master: report the new permissions a grant load would mint (read-only)';

    public function handle(ExternalGrantAnalyzer $analyzer): int
    {
        $this->info('READ-ONLY analysis — no grants or permissions are written.');
        $report = $analyzer->analyze((string) $this->option('connection'));

        $this->table(['Metric', 'Value'], [
            ['source rows', number_format($report['source_rows'])],
            ['resolved rows', number_format($report['resolved_rows'])],
            ['unresolved rows (no loaded user)', number_format($report['unresolved_rows'])],
            ['resolved users', number_format($report['resolved_users'])],
            ['unresolved users', number_format($report['unresolved_users'])],
            ['permissions already catalogued', number_format($report['permissions_catalogued'])],
            ['permissions to MINT (review)', number_format($report['permissions_to_mint'])],
            ['max grants for one user', number_format($report['max_grants_for_one_user'])],
        ]);

        $this->newLine();
        $this->line('New permissions to mint, by action:');
        foreach ($report['to_mint_by_action'] as $action => $count) {
            $this->line(sprintf('  %-18s %d', $action, $count));
        }

        Storage::put('students/external-grants-analysis-'.now()->format('Ymd_His').'.json', (string) json_encode($report, JSON_PRETTY_PRINT));
        $this->newLine();
        $this->comment('Proposal written to storage/app/students. Review before any grant load (halt-point 1).');

        return self::SUCCESS;
    }
}
