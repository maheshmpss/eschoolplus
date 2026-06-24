<?php

declare(strict_types=1);

namespace App\Support\Money;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Casts a pair of columns — `<key>` (BIGINT minor units) and `<key>_currency`
 * (CHAR(3)) — to and from a {@see Money} value object.
 *
 * Usage:
 *   protected function casts(): array
 *   {
 *       return ['amount' => MoneyCast::class];
 *   }
 *
 * Storing minor units as an integer column keeps money exact end to end; the
 * companion currency column makes the value self-describing.
 *
 * @implements CastsAttributes<Money, mixed>
 */
final class MoneyCast implements CastsAttributes
{
    public function __construct(private readonly string $defaultCurrency = Money::DEFAULT_CURRENCY) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Money
    {
        if ($value === null) {
            return null;
        }

        $currency = $attributes["{$key}_currency"] ?? $this->defaultCurrency;

        return Money::ofMinor((int) $value, (string) $currency);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null) {
            return [$key => null, "{$key}_currency" => null];
        }

        if (! $value instanceof Money) {
            throw new \InvalidArgumentException(
                'MoneyCast expects an '.Money::class.' instance, got '.get_debug_type($value)
            );
        }

        return [
            $key => $value->minorUnits,
            "{$key}_currency" => $value->currency,
        ];
    }
}
