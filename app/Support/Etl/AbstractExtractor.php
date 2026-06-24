<?php

declare(strict_types=1);

namespace App\Support\Etl;

use Generator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Base class for reading source rows from the read-only legacy connection in
 * memory-safe chunks. The connection is never written to.
 *
 * Subclasses define the source table (and may override {@see query()} to filter
 * or join). {@see extract()} yields associative rows lazily so multi-million-row
 * tables stream rather than load.
 */
abstract class AbstractExtractor
{
    /** The legacy table this extractor reads. */
    abstract public function sourceTable(): string;

    /** The read-only legacy connection name. */
    public function connectionName(): string
    {
        return 'legacy';
    }

    public function query(): Builder
    {
        return DB::connection($this->connectionName())->table($this->sourceTable());
    }

    public function count(): int
    {
        return $this->query()->count();
    }

    /**
     * Stream rows in chunks ordered by a stable key so re-runs are deterministic.
     *
     * @return Generator<int, array<string, mixed>>
     */
    public function extract(int $chunkSize = 1000, ?string $orderBy = null): Generator
    {
        $query = $this->query();
        $orderBy ??= $this->orderColumn();

        if ($orderBy !== null) {
            $query->orderBy($orderBy);
        }

        foreach ($query->lazy($chunkSize) as $row) {
            yield (array) $row;
        }
    }

    /**
     * Column to order streaming by (defaults to none). Override when the source
     * table has a stable key to keep chunked reads deterministic.
     */
    protected function orderColumn(): ?string
    {
        return null;
    }
}
