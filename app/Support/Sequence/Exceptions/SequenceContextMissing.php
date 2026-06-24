<?php

declare(strict_types=1);

namespace App\Support\Sequence\Exceptions;

use RuntimeException;

/**
 * Thrown when a sequence is requested without a resolvable school + academic
 * year (neither passed explicitly nor present in the TenantContext). Numbering
 * must always be scoped — an unscoped receipt number is a financial defect.
 */
final class SequenceContextMissing extends RuntimeException
{
    public static function for(string $series): self
    {
        return new self(
            "Cannot allocate from series '{$series}': a school_id and academic_year_id are required ".
            '(pass them explicitly or bind a TenantContext).'
        );
    }
}
