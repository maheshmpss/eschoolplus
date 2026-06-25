<?php

declare(strict_types=1);

namespace App\Domain\Identity\Etl\Console;

use App\Domain\Identity\Access\GrantReconciler;
use App\Domain\Identity\Etl\PostLoadVerifier;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Post-load reconciliation: re-runs the privilege-drift proof against the legacy
 * source and verifies that every loaded role assignment matches the approved
 * derivation exactly. Emits the final reconciliation report and fails if any
 * drift or mismatch is found.
 */
final class VerifyLoadCommand extends Command
{
    protected $signature = 'identity:verify-load {--connection=legacy}';

    protected $description = 'Verify loaded role assignments match the approved derivation; re-run the drift proof; emit the final report';

    public function handle(): int
    {
        $connection = (string) $this->option('connection');

        $reconciliation = (new GrantReconciler($connection))->reconcile();
        $verification = (new PostLoadVerifier($connection))->verify();

        $loss = collect($reconciliation['drift'])->sum(fn (array $r): int => count($r['missing']));
        $superAdmins = $reconciliation['super_admin_count'];
        $mismatches = count($verification['mismatches']);

        $stamp = Carbon::now()->format('Ymd_His');
        Storage::disk('local')->put(
            "identity/post-load-reconciliation-{$stamp}.json",
            (string) json_encode([
                'reconciliation' => $reconciliation,
                'verification' => $verification,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        );

        $this->table(['Check', 'Result'], [
            ['Loaded users verified', $verification['total']],
            ['Assignments matching derivation', $verification['matched'].' / '.$verification['total']],
            ['Mismatches (must be 0)', $mismatches],
            ['Auto Super Admins (must be 0)', $superAdmins],
            ['Privilege loss rows (must be 0)', $loss],
        ]);

        if ($mismatches > 0) {
            $this->error('Loaded assignments diverge from the approved derivation:');
            foreach ($verification['mismatches'] as $m) {
                $this->line("  user {$m['legacy_user_id']} ({$m['username']}): expected {$m['expected']}, got {$m['actual']}");
            }
        }

        if ($mismatches > 0 || $superAdmins > 0 || $loss > 0) {
            return self::FAILURE;
        }

        $this->info("All {$verification['matched']} loaded assignments match the dry-run exactly. Zero drift.");

        return self::SUCCESS;
    }
}
