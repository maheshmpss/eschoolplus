<?php

declare(strict_types=1);

namespace App\Support\Etl\Profiling;

use App\Support\Etl\AbstractTransformer;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Profiles the read-only legacy database for the data-quality issues the
 * Blueprint surfaced, and emits a {@see ProfileReport}. This is the Slice 0
 * deliverable that "profiles the legacy dump and emits a data-quality report".
 *
 * Checks (Part C.8): volume, backup/PK-less exclusion list, latin1/mojibake,
 * string-stored dates, orphan detection (implicit-FK misses), and per-year
 * duplicate identities. It only ever reads.
 */
final class DataQualityProfiler
{
    private readonly ConnectionInterface $legacy;

    private readonly string $database;

    public function __construct(string $connection = 'legacy')
    {
        $this->legacy = DB::connection($connection);
        $this->database = (string) $this->legacy->getDatabaseName();
    }

    public function profile(ProfileConfig $config): ProfileReport
    {
        $report = new ProfileReport($this->database);

        $this->profileVolumeAndExclusions($report, $config);
        $this->profileLatin1($report);
        $this->profileStringDates($report, $config);
        $this->profileOrphans($report, $config);
        $this->profileDuplicatesPerYear($report, $config);

        return $report;
    }

    private function profileVolumeAndExclusions(ProfileReport $report, ProfileConfig $config): void
    {
        $tables = $this->legacy->select(
            'SELECT TABLE_NAME, ENGINE, TABLE_COLLATION, TABLE_ROWS
             FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME',
            [$this->database],
        );

        $pkless = $this->tablesWithoutPrimaryKey();

        foreach ($tables as $t) {
            $name = $t->TABLE_NAME;
            $exact = (int) $this->legacy->table($name)->count();

            $report->add('volume', [
                'table' => $name,
                'engine' => $t->ENGINE,
                'collation' => $t->TABLE_COLLATION,
                'rows' => $exact,
            ]);

            $reasons = [];
            if ($this->looksLikeBackup($name) || in_array($name, $config->backupTableNames, true)) {
                $reasons[] = 'backup/dated table name';
            }
            if (in_array($name, $pkless, true)) {
                $reasons[] = 'no primary key';
            }
            if ($t->ENGINE !== null && strtoupper((string) $t->ENGINE) !== 'INNODB') {
                $reasons[] = 'non-InnoDB engine ('.$t->ENGINE.')';
            }

            if ($reasons !== []) {
                $report->add('backup_exclusions', [
                    'table' => $name,
                    'rows' => $exact,
                    'reason' => implode('; ', $reasons),
                ]);
            }
        }
    }

    private function profileLatin1(ProfileReport $report): void
    {
        $columns = $this->legacy->select(
            "SELECT TABLE_NAME, COLUMN_NAME, CHARACTER_SET_NAME
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND CHARACTER_SET_NAME LIKE 'latin1%'
             ORDER BY TABLE_NAME, COLUMN_NAME",
            [$this->database],
        );

        $byTable = [];
        foreach ($columns as $c) {
            $byTable[$c->TABLE_NAME][] = $c->COLUMN_NAME;
        }

        foreach ($byTable as $table => $cols) {
            $report->add('latin1_mojibake', [
                'table' => $table,
                'latin1_columns' => implode(', ', $cols),
                'risk' => 'charset latin1 → convert to utf8mb4 with mojibake repair on load',
            ]);
        }
    }

    private function profileStringDates(ProfileReport $report, ProfileConfig $config): void
    {
        $transformer = new class extends AbstractTransformer
        {
            public function transform(array $row): array
            {
                return $row;
            }

            public function tryParse(mixed $v): bool
            {
                try {
                    $this->parseDate($v);

                    return true;
                } catch (\Throwable) {
                    return false;
                }
            }
        };

        foreach ($config->dateColumns as $spec) {
            if (! $this->tableExists($spec['table'])) {
                continue;
            }

            $values = $this->legacy->table($spec['table'])
                ->whereNotNull($spec['column'])
                ->limit(5000)
                ->pluck($spec['column']);

            $failures = [];
            foreach ($values as $value) {
                if (trim((string) $value) !== '' && ! $transformer->tryParse($value)) {
                    $failures[] = (string) $value;
                }
            }

            if ($failures !== []) {
                $report->add('string_dates', [
                    'table' => $spec['table'],
                    'column' => $spec['column'],
                    'sampled' => $values->count(),
                    'parse_failures' => count($failures),
                    'examples' => implode(' | ', array_slice(array_unique($failures), 0, 5)),
                ]);
            }
        }
    }

    private function profileOrphans(ProfileReport $report, ProfileConfig $config): void
    {
        foreach ($config->implicitForeignKeys as $fk) {
            if (! $this->tableExists($fk['child_table']) || ! $this->tableExists($fk['parent_table'])) {
                continue;
            }

            $orphans = (int) $this->legacy->table($fk['child_table'].' as c')
                ->leftJoin($fk['parent_table'].' as p', 'c.'.$fk['child_column'], '=', 'p.'.$fk['parent_column'])
                ->whereNotNull('c.'.$fk['child_column'])
                ->where('c.'.$fk['child_column'], '!=', '')
                ->whereNull('p.'.$fk['parent_column'])
                ->count();

            if ($orphans > 0) {
                $report->add('orphans', [
                    'child' => $fk['child_table'].'.'.$fk['child_column'],
                    'parent' => $fk['parent_table'].'.'.$fk['parent_column'],
                    'orphan_rows' => $orphans,
                    'handling' => 'quarantine on load with reason code unresolved_fk',
                ]);
            }
        }
    }

    private function profileDuplicatesPerYear(ProfileReport $report, ProfileConfig $config): void
    {
        foreach ($config->perYearIdentities as $spec) {
            if (! $this->tableExists($spec['table'])) {
                continue;
            }

            $identity = implode(', ', $spec['identity']);

            $rows = $this->legacy->table($spec['table'])
                ->selectRaw("$identity, COUNT(*) as row_count, COUNT(DISTINCT {$spec['year_column']}) as year_count")
                ->groupBy($spec['identity'])
                ->havingRaw('COUNT(*) > 1')
                ->get();

            if ($rows->isNotEmpty()) {
                $report->add('duplicates_per_year', [
                    'table' => $spec['table'],
                    'identity' => $identity,
                    'year_column' => $spec['year_column'],
                    'duplicated_identities' => $rows->count(),
                    'note' => 'collapse to one identity + many year-scoped enrolments (D-3)',
                ]);
            }
        }
    }

    /** @return list<string> */
    private function tablesWithoutPrimaryKey(): array
    {
        $rows = $this->legacy->select(
            "SELECT t.TABLE_NAME
             FROM information_schema.TABLES t
             LEFT JOIN information_schema.TABLE_CONSTRAINTS c
               ON c.TABLE_SCHEMA = t.TABLE_SCHEMA AND c.TABLE_NAME = t.TABLE_NAME
               AND c.CONSTRAINT_TYPE = 'PRIMARY KEY'
             WHERE t.TABLE_SCHEMA = ? AND t.TABLE_TYPE = 'BASE TABLE' AND c.CONSTRAINT_NAME IS NULL",
            [$this->database],
        );

        return array_map(fn ($r) => $r->TABLE_NAME, $rows);
    }

    private function looksLikeBackup(string $table): bool
    {
        return preg_match('/_old$/i', $table) === 1
            || preg_match('/\d{2}[-_]\d{2}[-_]\d{4}/', $table) === 1
            || preg_match('/_bkp|_backup|_copy/i', $table) === 1;
    }

    private function tableExists(string $table): bool
    {
        return $this->legacy->getSchemaBuilder()->hasTable($table);
    }
}
