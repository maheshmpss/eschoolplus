<?php

declare(strict_types=1);

namespace App\Domain\Students\Etl;

/**
 * Accumulates the student-import outcome for the reconciliation gate (ADR-013):
 * every source row is accounted for as imported, quarantined, or junk-excluded.
 */
final class StudentImportReport
{
    public bool $dryRun = true;

    public int $sourceRows = 0;

    /** Clean source rows that produced an enrolment. */
    public int $rowsImported = 0;

    public int $studentsCreated = 0;

    public int $enrolmentsCreated = 0;

    public int $guardiansCreated = 0;

    public int $addressesCreated = 0;

    public int $medicalCreated = 0;

    public int $transportCreated = 0;

    public int $contactsCreated = 0;

    public int $rowsJunk = 0;

    public int $rowsQuarantined = 0;

    /** @var array<string, int> reason_code => count */
    public array $quarantineByReason = [];

    /** @var array<string, int> informational tag => count */
    public array $quarantineTags = [];

    public function quarantine(string $reasonCode): void
    {
        $this->rowsQuarantined++;
        $this->quarantineByReason[$reasonCode] = ($this->quarantineByReason[$reasonCode] ?? 0) + 1;
    }

    public function junk(): void
    {
        $this->rowsJunk++;
        $this->quarantineByReason['junk_empty_row'] = ($this->quarantineByReason['junk_empty_row'] ?? 0) + 1;
    }

    public function tag(string $tag): void
    {
        $this->quarantineTags[$tag] = ($this->quarantineTags[$tag] ?? 0) + 1;
    }

    /** All source rows accounted for? (the reconciliation invariant) */
    public function reconciles(): bool
    {
        return $this->accountedFor() === $this->sourceRows;
    }

    public function accountedFor(): int
    {
        return $this->rowsImported + $this->rowsQuarantined + $this->rowsJunk;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'dry_run' => $this->dryRun,
            'source_rows' => $this->sourceRows,
            'accounted_for' => $this->accountedFor(),
            'reconciles' => $this->reconciles(),
            'rows_imported' => $this->rowsImported,
            'rows_quarantined' => $this->rowsQuarantined,
            'rows_junk' => $this->rowsJunk,
            'students_created' => $this->studentsCreated,
            'enrolments_created' => $this->enrolmentsCreated,
            'guardians_created' => $this->guardiansCreated,
            'contacts_created' => $this->contactsCreated,
            'addresses_created' => $this->addressesCreated,
            'medical_created' => $this->medicalCreated,
            'transport_created' => $this->transportCreated,
            'quarantine_by_reason' => $this->quarantineByReason,
            'quarantine_tags' => $this->quarantineTags,
        ];
    }
}
