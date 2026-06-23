<?php

declare(strict_types=1);

namespace App\Support\Etl\Mapping;

/**
 * A field-mapping dictionary entry for one legacy table: its target, whether it
 * is included in migration, and the column-by-column map. This is the contract
 * each data slice executes against and reviewers check at the Acceptance gate.
 */
final class FieldMapping
{
    /** @var list<ColumnMapping> */
    private array $columns = [];

    public function __construct(
        public readonly string $legacyTable,
        public readonly ?string $targetTable = null,
        public readonly bool $include = true,
        public readonly ?string $note = null,
    ) {}

    public function column(ColumnMapping $mapping): self
    {
        $this->columns[] = $mapping;

        return $this;
    }

    /** @return list<ColumnMapping> */
    public function columns(): array
    {
        return $this->columns;
    }

    /** @return list<string> */
    public function mappedLegacyColumns(): array
    {
        return array_values(array_filter(array_map(
            fn (ColumnMapping $c) => $c->legacyColumn,
            $this->columns,
        )));
    }

    public function toMarkdown(): string
    {
        $include = $this->include ? 'yes' : 'no';
        $out = "## `{$this->legacyTable}` → `".($this->targetTable ?? '—')."`\n\n";
        $out .= "**Include:** {$include}.";
        if ($this->note !== null) {
            $out .= " **Note:** {$this->note}";
        }
        $out .= "\n\n";
        $out .= "| Legacy column | Legacy type | → Target | Target type | Transform / derivation | Status | Notes |\n";
        $out .= "| --- | --- | --- | --- | --- | --- | --- |\n";

        foreach ($this->columns as $c) {
            $out .= '| '.implode(' | ', [
                $c->legacyColumn,
                $c->legacyType ?? '',
                $c->targetColumn ?? '—',
                $c->targetType ?? '',
                $c->transform ?? '',
                $c->status,
                $c->notes ?? '',
            ])." |\n";
        }

        return $out."\n";
    }
}
