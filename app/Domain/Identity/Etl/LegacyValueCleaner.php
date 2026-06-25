<?php

declare(strict_types=1);

namespace App\Domain\Identity\Etl;

use App\Support\Etl\AbstractTransformer;

/**
 * Exposes the ETL transform helpers (latin1/mojibake repair, loose date parsing)
 * as public methods for the identity loader, which upserts directly rather than
 * running a single-table pipeline. Reuses the sanctioned cleaning logic in
 * {@see AbstractTransformer} instead of re-implementing it.
 */
final class LegacyValueCleaner extends AbstractTransformer
{
    /** @param array<string, mixed> $row */
    public function transform(array $row): array
    {
        return $row;
    }

    public function text(mixed $value): ?string
    {
        return $this->cleanText($value);
    }

    public function date(mixed $value): ?string
    {
        return $this->parseDate($value);
    }
}
