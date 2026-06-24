<?php

declare(strict_types=1);

namespace App\Support\Etl;

use Illuminate\Support\Carbon;

/**
 * Base class for legacy→target row transforms. Subclasses implement
 * {@see transform()}, returning the target-shaped row or throwing
 * {@see RejectRecord} to quarantine it.
 *
 * Provides the recurring legacy clean-ups called out in the field-mapping
 * dictionary: varchar→DATE parsing, latin1→utf8mb4 repair, and loose int/bool
 * coercion — so each concrete transformer stays small.
 *
 * @param  array<string, mixed>  $row
 * @return array<string, mixed>
 */
abstract class AbstractTransformer
{
    abstract public function transform(array $row): array;

    /**
     * Parse a legacy date that may be a real DATE or a varchar in any of the
     * common legacy formats. Returns Y-m-d, null for blank, or rejects.
     */
    protected function parseDate(mixed $value, string $field = 'date'): ?string
    {
        if ($value === null || trim((string) $value) === '' || $value === '0000-00-00') {
            return null;
        }

        $value = trim((string) $value);

        foreach (['Y-m-d H:i:s', 'Y-m-d', 'd-m-Y', 'd/m/Y', 'm/d/Y', 'd-M-Y'] as $format) {
            // Carbon throws on trailing/short data for a non-matching format, so
            // each attempt is isolated and we fall through to the next format.
            try {
                $parsed = Carbon::createFromFormat('!'.$format, $value);
            } catch (\Throwable) {
                continue;
            }

            if ($parsed->format($format) === $value) {
                return $parsed->format('Y-m-d');
            }
        }

        // Last resort: strtotime, but reject if it cannot be understood.
        $ts = strtotime($value);
        if ($ts === false) {
            throw RejectRecord::make('unparseable_date', "Unparseable {$field}: '{$value}'");
        }

        return date('Y-m-d', $ts);
    }

    /** Repair a latin1/mojibake string into clean utf8mb4. */
    protected function cleanText(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = (string) $value;

        if (! mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
        }

        return $value;
    }

    protected function toInt(mixed $value): ?int
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        return (int) $value;
    }

    protected function toBool(mixed $value): bool
    {
        return in_array((string) $value, ['1', 'true', 'yes', 'y'], true);
    }
}
