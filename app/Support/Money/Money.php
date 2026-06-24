<?php

declare(strict_types=1);

namespace App\Support\Money;

use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * An immutable money value object.
 *
 * Amounts are stored as an integer number of minor units (e.g. paise for INR)
 * so that no float ever participates in a financial calculation (invariant
 * B.1#5 — "Money is exact"). All arithmetic and rounding is centralised here;
 * domain code must never add/subtract raw amounts itself.
 */
final class Money implements JsonSerializable, Stringable
{
    /**
     * @param  int  $minorUnits  amount in the currency's smallest unit (e.g. paise)
     * @param  non-empty-string  $currency  ISO 4217 alpha code
     */
    public function __construct(
        public readonly int $minorUnits,
        public readonly string $currency = self::DEFAULT_CURRENCY,
    ) {
        if (strlen($currency) !== 3) {
            throw new InvalidArgumentException("Invalid currency code: {$currency}");
        }
    }

    public const DEFAULT_CURRENCY = 'INR';

    /** Minor units per major unit for the supported currencies. */
    private const SUBUNITS = [
        'INR' => 100,
        'USD' => 100,
        'EUR' => 100,
    ];

    public static function ofMinor(int $minorUnits, string $currency = self::DEFAULT_CURRENCY): self
    {
        return new self($minorUnits, strtoupper($currency));
    }

    /**
     * Build from a major-unit decimal string (e.g. "1234.50"). A string is
     * required — passing a float would defeat the exactness guarantee.
     */
    public static function ofMajor(string $amount, string $currency = self::DEFAULT_CURRENCY): self
    {
        $currency = strtoupper($currency);
        $subunits = self::subunitsFor($currency);

        if (! preg_match('/^-?\d+(\.\d+)?$/', $amount)) {
            throw new InvalidArgumentException("Invalid money amount: {$amount}");
        }

        $negative = str_starts_with($amount, '-');
        $amount = ltrim($amount, '-');
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');

        $scale = (int) log10($subunits);
        $fraction = str_pad(substr($fraction, 0, $scale), $scale, '0');

        $minor = ((int) $whole) * $subunits + (int) $fraction;

        return new self($negative ? -$minor : $minor, $currency);
    }

    public static function zero(string $currency = self::DEFAULT_CURRENCY): self
    {
        return new self(0, strtoupper($currency));
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minorUnits + $other->minorUnits, $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minorUnits - $other->minorUnits, $this->currency);
    }

    /** Multiply by an integer quantity (e.g. unit price × count). Stays exact. */
    public function multiply(int $factor): self
    {
        return new self($this->minorUnits * $factor, $this->currency);
    }

    public function isZero(): bool
    {
        return $this->minorUnits === 0;
    }

    public function isNegative(): bool
    {
        return $this->minorUnits < 0;
    }

    public function equals(self $other): bool
    {
        return $this->minorUnits === $other->minorUnits && $this->currency === $other->currency;
    }

    /** Decimal string in major units, suitable for display/DECIMAL storage. */
    public function toMajorString(): string
    {
        $subunits = self::subunitsFor($this->currency);
        $scale = (int) log10($subunits);
        $sign = $this->minorUnits < 0 ? '-' : '';
        $abs = abs($this->minorUnits);
        $whole = intdiv($abs, $subunits);
        $fraction = str_pad((string) ($abs % $subunits), $scale, '0', STR_PAD_LEFT);

        return "{$sign}{$whole}.{$fraction}";
    }

    public function __toString(): string
    {
        return "{$this->currency} {$this->toMajorString()}";
    }

    /** @return array{minor_units: int, currency: string} */
    public function jsonSerialize(): array
    {
        return [
            'minor_units' => $this->minorUnits,
            'currency' => $this->currency,
        ];
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException(
                "Currency mismatch: {$this->currency} vs {$other->currency}"
            );
        }
    }

    private static function subunitsFor(string $currency): int
    {
        return self::SUBUNITS[$currency]
            ?? throw new InvalidArgumentException("Unsupported currency: {$currency}");
    }
}
