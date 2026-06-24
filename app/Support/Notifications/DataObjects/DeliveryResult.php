<?php

declare(strict_types=1);

namespace App\Support\Notifications\DataObjects;

/**
 * The outcome a channel returns after attempting delivery.
 */
final readonly class DeliveryResult
{
    /**
     * @param  array<string, mixed>  $meta
     */
    private function __construct(
        public bool $delivered,
        public ?string $providerMessageId = null,
        public ?string $error = null,
        public array $meta = [],
    ) {}

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function sent(?string $providerMessageId = null, array $meta = []): self
    {
        return new self(true, $providerMessageId, null, $meta);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function failed(string $error, array $meta = []): self
    {
        return new self(false, null, $error, $meta);
    }
}
