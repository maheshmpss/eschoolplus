<?php

declare(strict_types=1);

namespace App\Domain\Identity\Access\Console;

use App\Domain\Identity\Access\GrantReconciler;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Dry-run the Slice 1 grant reconciliation: derive every legacy user's role,
 * reconcile their legacy grants against the new role/permission set, and write a
 * JSON + Markdown report. Reads the legacy database **read-only** and writes no
 * grants — this is the evidence reviewed at the second HALT before the real load.
 *
 * `--dry-run` is the default and the only mode this command supports; it is named
 * explicitly so the intent is unmistakable in CI logs and runbooks.
 */
final class ReconcileGrantsCommand extends Command
{
    protected $signature = 'identity:reconcile-grants {--connection=legacy} {--dry-run : No-op flag; this command never writes}';

    protected $description = 'Dry-run reconcile legacy permission schemes against the new RBAC model (no writes)';

    public function handle(): int
    {
        $report = (new GrantReconciler((string) $this->option('connection')))->reconcile();

        $stamp = Carbon::now()->format('Ymd_His');
        $jsonPath = "identity/grant-reconciliation-{$stamp}.json";
        $mdPath = "identity/grant-reconciliation-{$stamp}.md";

        Storage::disk('local')->put($jsonPath, (string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        Storage::disk('local')->put($mdPath, $this->toMarkdown($report));

        $loss = $this->privilegeLoss($report);
        $dangling = $report['catalogue_integrity']['dangling_role_permissions'] ?? [];

        $this->info('Grant reconciliation (DRY-RUN — no writes) written:');
        $this->line('  '.Storage::disk('local')->path($mdPath));
        $this->newLine();

        $this->table(['Check', 'Result'], [
            ['Live users', (string) $report['live_user_count']],
            ['Auto Super Admins (must be 0)', (string) $report['super_admin_count']],
            ['Quarantined / flagged users', (string) count($report['quarantined'])],
            ['Privilege LOSS rows (must be 0)', (string) $loss],
            ['Dangling role permissions (must be 0)', (string) count($dangling)],
            ['user_master live / orphaned', $report['user_master']['live'].' / '.$report['user_master']['orphaned']],
            ['externaluser_master', $report['externaluser_master']['status'].' ('.($report['externaluser_master']['rows'] ?? 0).' rows)'],
        ]);

        if ($loss > 0 || $report['super_admin_count'] > 0 || $dangling !== []) {
            $this->error('Reconciliation found drift — review before any grant load.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('No privilege loss, no auto Super Admin, no dangling permissions. Safe to review for grant load.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function privilegeLoss(array $report): int
    {
        $loss = 0;

        foreach ($report['drift'] as $row) {
            $loss += count($row['missing']);
        }

        return $loss;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function toMarkdown(array $report): string
    {
        $lines = [];
        $lines[] = '# Slice 1 — Grant Reconciliation (DRY-RUN)';
        $lines[] = '';
        $lines[] = "_Source: `{$report['connection']}` (read-only). No grants were written._";
        $lines[] = '';
        $lines[] = '## Role derivation';
        $lines[] = '';
        $lines[] = '| Role | assigned | flagged | quarantined |';
        $lines[] = '|---|---|---|---|';

        foreach ($report['role_distribution'] as $role => $byStatus) {
            $lines[] = sprintf(
                '| %s | %d | %d | %d |',
                $role,
                $byStatus['assigned'] ?? 0,
                $byStatus['flagged'] ?? 0,
                $byStatus['quarantined'] ?? 0,
            );
        }

        $lines[] = '';
        $lines[] = "**Auto Super Admins:** {$report['super_admin_count']} (must be 0)";
        $lines[] = '';
        $lines[] = '## Privilege drift (live users with explicit `user_master` grants)';
        $lines[] = '';
        $lines[] = '| user_id | role | legacy perms | new perms | MISSING (loss) |';
        $lines[] = '|---|---|---|---|---|';

        foreach ($report['drift'] as $row) {
            $lines[] = sprintf(
                '| %d | %s | %d | %d | %s |',
                $row['user_id'],
                $row['role'] ?? '—',
                $row['legacy_permission_count'],
                $row['new_permission_count'],
                $row['missing'] === [] ? 'none ✅' : implode(', ', $row['missing']),
            );
        }

        $lines[] = '';
        $lines[] = '## Orphaned / deferred (explicitly listed — not dropped)';
        $lines[] = '';
        $lines[] = "- `user_master`: {$report['user_master']['live']} live, {$report['user_master']['orphaned']} orphaned (deleted users)";
        $lines[] = "- `externaluser_master`: **{$report['externaluser_master']['status']}** — "
            .($report['externaluser_master']['rows'] ?? 0).' rows, '
            .($report['externaluser_master']['live_users'] ?? 0).' live users affected';
        $lines[] = "- `user_authorisations`: {$report['user_authorisations']['resolved_live']} of "
            .($report['user_authorisations']['distinct_usernames'] ?? 0).' usernames resolve ('.$report['user_authorisations']['status'].')';
        $lines[] = '';
        $lines[] = '## Quarantined / flagged users';
        $lines[] = '';

        if ($report['quarantined'] === []) {
            $lines[] = '_none_';
        } else {
            $lines[] = '| user_id | status | role | reason |';
            $lines[] = '|---|---|---|---|';
            foreach ($report['quarantined'] as $q) {
                $lines[] = sprintf('| %d | %s | %s | %s |', $q['user_id'], $q['status'], $q['role'] ?? '—', $q['reason']);
            }
        }

        $lines[] = '';

        return implode("\n", $lines)."\n";
    }
}
