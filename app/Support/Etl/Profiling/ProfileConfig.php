<?php

declare(strict_types=1);

namespace App\Support\Etl\Profiling;

/**
 * Declarative inputs for the profiler. The legacy schema has almost no real
 * foreign keys, so implicit relationships and per-year identity keys must be
 * declared here (sourced from the field-mapping dictionary) for orphan and
 * duplicate detection. Date hints flag varchar columns that actually hold dates.
 */
final class ProfileConfig
{
    /**
     * @param  list<array{child_table: string, child_column: string, parent_table: string, parent_column: string}>  $implicitForeignKeys
     * @param  list<array{table: string, identity: list<string>, year_column: string}>  $perYearIdentities
     * @param  list<array{table: string, column: string}>  $dateColumns
     * @param  list<string>  $backupTableNames  explicit known backup tables to always exclude
     */
    public function __construct(
        public readonly array $implicitForeignKeys = [],
        public readonly array $perYearIdentities = [],
        public readonly array $dateColumns = [],
        public readonly array $backupTableNames = [],
    ) {}

    /**
     * The default config for the eSchoolPlus legacy dump, derived from the
     * Blueprint + Slice 1 field-mapping dictionary (F1, F6, F7, and the backup
     * tables listed in F.3).
     */
    public static function eschoolplus(): self
    {
        return new self(
            implicitForeignKeys: [
                // F1: users.numSchoolCode (varchar) → school_master.numSchoolCode (int).
                ['child_table' => 'users', 'child_column' => 'numSchoolCode',
                    'parent_table' => 'school_master', 'parent_column' => 'numSchoolCode'],
            ],
            perYearIdentities: [
                // D-3 / F7: student rows duplicated per academic year (txtYear).
                ['table' => 'student_master', 'identity' => ['grno'], 'year_column' => 'txtYear'],
            ],
            dateColumns: [
                // F6: loosely-typed varchar date/datetime fields.
                ['table' => 'users_activity', 'column' => 'created_at'],
            ],
            backupTableNames: [
                'student_master_30_06_2023',
                'category_master_old',
                'RegFeeRecp_old',
                'pre_primary_admission_form_19-10-2022',
            ],
        );
    }
}
