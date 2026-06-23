<?php

declare(strict_types=1);

namespace App\Support\Etl\Mapping;

use Illuminate\Support\Facades\DB;

/**
 * Field-mapping dictionary tooling: introspects a legacy table on the read-only
 * connection and scaffolds a {@see FieldMapping} pre-filled with every legacy
 * column and its type, ready for an engineer to assign targets/transforms. It
 * also validates an existing mapping against the live schema to catch drift
 * (columns dropped or renamed since the dictionary was written).
 */
final class MappingScaffolder
{
    public function __construct(private readonly string $connection = 'legacy') {}

    public function scaffold(string $legacyTable, ?string $targetTable = null): FieldMapping
    {
        $mapping = new FieldMapping($legacyTable, $targetTable);

        foreach ($this->legacyColumns($legacyTable) as $col) {
            $mapping->column(new ColumnMapping(
                legacyColumn: $col->COLUMN_NAME,
                legacyType: $col->COLUMN_TYPE,
                status: ColumnMapping::NEEDS_DECISION,
                notes: $this->hint($col),
            ));
        }

        return $mapping;
    }

    /**
     * Legacy columns named in the mapping that no longer exist in the source.
     *
     * @return list<string>
     */
    public function unknownColumns(FieldMapping $mapping): array
    {
        $live = array_map(fn ($c) => $c->COLUMN_NAME, $this->legacyColumns($mapping->legacyTable));

        return array_values(array_diff($mapping->mappedLegacyColumns(), $live));
    }

    /**
     * Live legacy columns the mapping has not yet accounted for.
     *
     * @return list<string>
     */
    public function unmappedColumns(FieldMapping $mapping): array
    {
        $live = array_map(fn ($c) => $c->COLUMN_NAME, $this->legacyColumns($mapping->legacyTable));

        return array_values(array_diff($live, $mapping->mappedLegacyColumns()));
    }

    /** @return array<int, object> */
    private function legacyColumns(string $table): array
    {
        return DB::connection($this->connection)->select(
            'SELECT COLUMN_NAME, COLUMN_TYPE, CHARACTER_SET_NAME, IS_NULLABLE
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
            [DB::connection($this->connection)->getDatabaseName(), $table],
        );
    }

    private function hint(object $col): ?string
    {
        $hints = [];

        if (preg_match('/^(txt|num|dt|bl|flt)/', $col->COLUMN_NAME)) {
            $hints[] = 'Hungarian prefix → drop in target name';
        }
        if (($col->CHARACTER_SET_NAME ?? '') === 'latin1') {
            $hints[] = 'latin1 → utf8mb4';
        }
        if (preg_match('/date|dt_|_dt|dob/i', $col->COLUMN_NAME) && stripos($col->COLUMN_TYPE, 'varchar') !== false) {
            $hints[] = 'varchar date → DATE';
        }
        if (preg_match('/password|secret|key/i', $col->COLUMN_NAME)) {
            $hints[] = 'SECURITY: do not migrate plaintext secrets';
        }

        return $hints === [] ? null : implode('; ', $hints);
    }
}
