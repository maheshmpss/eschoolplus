<?php

declare(strict_types=1);

namespace App\Support\Etl;

use RuntimeException;

/**
 * Thrown by a transformer to reject a source row into quarantine with a reason
 * code, rather than guessing or silently dropping it (E.2 "ambiguity halts").
 */
final class RejectRecord extends RuntimeException
{
    public function __construct(
        public readonly string $reasonCode,
        string $reason,
        public readonly ?string $recordKey = null,
    ) {
        parent::__construct($reason);
    }

    public static function make(string $reasonCode, string $reason, ?string $recordKey = null): self
    {
        return new self($reasonCode, $reason, $recordKey);
    }
}
