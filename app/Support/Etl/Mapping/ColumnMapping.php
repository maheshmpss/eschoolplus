<?php

declare(strict_types=1);

namespace App\Support\Etl\Mapping;

/**
 * One legacy-column → target-column row of a field-mapping dictionary (F.3).
 */
final readonly class ColumnMapping
{
    public const MAPPED = 'mapped';            // ☐ planned

    public const NEEDS_DECISION = 'needs_decision'; // ◐

    public const RECONCILED = 'reconciled';    // ✅ migrated + reconciled

    public function __construct(
        public string $legacyColumn,
        public ?string $legacyType = null,
        public ?string $targetColumn = null,
        public ?string $targetType = null,
        public ?string $transform = null,
        public string $status = self::MAPPED,
        public ?string $notes = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'legacy_column' => $this->legacyColumn,
            'legacy_type' => $this->legacyType,
            'target_column' => $this->targetColumn,
            'target_type' => $this->targetType,
            'transform' => $this->transform,
            'status' => $this->status,
            'notes' => $this->notes,
        ];
    }
}
