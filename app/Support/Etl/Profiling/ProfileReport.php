<?php

declare(strict_types=1);

namespace App\Support\Etl\Profiling;

/**
 * The structured result of a data-quality profiling run. Findings are grouped by
 * category (volume, backup_exclusions, latin1_mojibake, string_dates, orphans,
 * duplicates_per_year) and can be rendered as an array, JSON, or a Markdown
 * report for stakeholders.
 */
final class ProfileReport
{
    /** @var array<string, list<array<string, mixed>>> */
    private array $findings = [];

    private string $database;

    public function __construct(string $database)
    {
        $this->database = $database;
    }

    /**
     * @param  array<string, mixed>  $finding
     */
    public function add(string $category, array $finding): void
    {
        $this->findings[$category][] = $finding;
    }

    /** @return list<array<string, mixed>> */
    public function category(string $category): array
    {
        return $this->findings[$category] ?? [];
    }

    public function count(string $category): int
    {
        return count($this->findings[$category] ?? []);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'database' => $this->database,
            'generated_at' => now()->toIso8601String(),
            'totals' => array_map(fn (array $items) => count($items), $this->findings),
            'findings' => $this->findings,
        ];
    }

    public function toJson(): string
    {
        return json_encode($this->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function toMarkdown(): string
    {
        $out = "# Legacy Data-Quality Profile — `{$this->database}`\n\n";
        $out .= 'Generated: '.now()->toDateTimeString()."\n\n";

        $labels = [
            'volume' => 'Volume (row counts)',
            'backup_exclusions' => 'Backup / PK-less tables to EXCLUDE',
            'latin1_mojibake' => 'latin1 / mojibake risk',
            'string_dates' => 'String-stored dates (parse failures)',
            'orphans' => 'Orphans (implicit FK misses)',
            'duplicates_per_year' => 'Per-year duplicate identities',
        ];

        foreach ($labels as $key => $label) {
            $items = $this->findings[$key] ?? [];
            $out .= "## {$label} — ".count($items)." finding(s)\n\n";

            if ($items === []) {
                $out .= "_None detected._\n\n";

                continue;
            }

            $columns = array_keys($items[0]);
            $out .= '| '.implode(' | ', $columns)." |\n";
            $out .= '| '.implode(' | ', array_fill(0, count($columns), '---'))." |\n";
            foreach ($items as $item) {
                $out .= '| '.implode(' | ', array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $item))." |\n";
            }
            $out .= "\n";
        }

        return $out;
    }
}
