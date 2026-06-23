<?php

declare(strict_types=1);

namespace App\Support\Sequence;

/**
 * The result of a sequence allocation: the raw monotonic integer plus the
 * formatted, human-facing string (prefix + zero-padding), e.g. 42 → "REC-000042".
 */
final readonly class AllocatedNumber
{
    public function __construct(
        public int $number,
        public string $formatted,
        public string $series,
        public int $schoolId,
        public int $academicYearId,
    ) {}

    public function __toString(): string
    {
        return $this->formatted;
    }
}
