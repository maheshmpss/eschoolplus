<?php

declare(strict_types=1);

namespace App\Support\Etl;

use Illuminate\Support\Facades\DB;

/**
 * Base class for idempotent, re-runnable loads into the TARGET database
 * (invariant B.8 — "no data backfill that can't be re-run"). Loads upsert on a
 * declared unique key so running the same batch twice yields the same result.
 *
 * This is the only sanctioned path that writes migrated legacy data.
 */
abstract class AbstractLoader
{
    /** Target table to upsert into (default connection). */
    abstract public function targetTable(): string;

    /**
     * Columns forming the natural/unique key used to detect an existing row.
     *
     * @return list<string>
     */
    abstract public function uniqueBy(): array;

    public function connectionName(): ?string
    {
        return null; // default app connection
    }

    /**
     * Upsert a single transformed row. Columns not in the unique key are updated.
     *
     * @param  array<string, mixed>  $row
     */
    public function load(array $row): void
    {
        $updateColumns = array_values(array_diff(array_keys($row), $this->uniqueBy()));

        DB::connection($this->connectionName())
            ->table($this->targetTable())
            ->upsert([$row], $this->uniqueBy(), $updateColumns);
    }
}
