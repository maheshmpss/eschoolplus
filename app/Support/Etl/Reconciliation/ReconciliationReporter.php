<?php

declare(strict_types=1);

namespace App\Support\Etl\Reconciliation;

use Illuminate\Support\Facades\DB;

/**
 * Compares legacy vs target after a migration: row counts, domain totals (sums),
 * and column checksums. Feeds the Acceptance gate ("data reconciliation passes")
 * for every data slice. Slice 0 ships the tool; data slices supply the specs.
 */
final class ReconciliationReporter
{
    public function __construct(
        private readonly string $legacyConnection = 'legacy',
        private readonly ?string $targetConnection = null,
    ) {}

    /**
     * Compare row counts of a legacy table and a target table.
     *
     * @return array{check: string, legacy: int, target: int, delta: int, matches: bool}
     */
    public function rowCount(string $legacyTable, string $targetTable, ?callable $targetScope = null): array
    {
        $legacy = (int) DB::connection($this->legacyConnection)->table($legacyTable)->count();

        $targetQuery = DB::connection($this->targetConnection)->table($targetTable);
        if ($targetScope !== null) {
            $targetScope($targetQuery);
        }
        $target = (int) $targetQuery->count();

        return [
            'check' => "row_count:{$legacyTable}→{$targetTable}",
            'legacy' => $legacy,
            'target' => $target,
            'delta' => $target - $legacy,
            'matches' => $legacy === $target,
        ];
    }

    /**
     * Compare a domain total (SUM of a column) between legacy and target. Used
     * for money reconciliation (e.g. total collection) at zero tolerance.
     *
     * @return array{check: string, legacy: string, target: string, matches: bool}
     */
    public function sum(string $legacyTable, string $legacyColumn, string $targetTable, string $targetColumn): array
    {
        $legacy = (string) DB::connection($this->legacyConnection)->table($legacyTable)->sum($legacyColumn);
        $target = (string) DB::connection($this->targetConnection)->table($targetTable)->sum($targetColumn);

        return [
            'check' => "sum:{$legacyTable}.{$legacyColumn}→{$targetTable}.{$targetColumn}",
            'legacy' => $legacy,
            'target' => $target,
            'matches' => bccomp($legacy ?: '0', $target ?: '0', 4) === 0,
        ];
    }

    /**
     * Order-independent checksum over a set of columns, for verifying that the
     * exact same values migrated (not just the same count).
     *
     * @param  list<string>  $columns
     * @return array{check: string, legacy: int, target: int, matches: bool}
     */
    public function checksum(string $legacyTable, string $targetTable, array $columns): array
    {
        $expr = "CONCAT_WS('|', ".implode(', ', array_map(fn ($c) => "COALESCE($c,'')", $columns)).')';

        $legacy = (int) DB::connection($this->legacyConnection)
            ->table($legacyTable)
            ->selectRaw("COALESCE(BIT_XOR(CRC32($expr)), 0) as ck")
            ->value('ck');

        $target = (int) DB::connection($this->targetConnection)
            ->table($targetTable)
            ->selectRaw("COALESCE(BIT_XOR(CRC32($expr)), 0) as ck")
            ->value('ck');

        return [
            'check' => "checksum:{$legacyTable}→{$targetTable}",
            'legacy' => $legacy,
            'target' => $target,
            'matches' => $legacy === $target,
        ];
    }
}
