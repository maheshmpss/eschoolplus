<?php

declare(strict_types=1);

namespace App\Support\Sequence;

use App\Support\Sequence\Exceptions\SequenceContextMissing;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

/**
 * The single service that issues numbered series (receipts, bus receipts,
 * refunds, inventory receipts, purchase orders). This is the D-2 fix.
 *
 * Allocation is transaction-safe: the cursor row for (school, year, series) is
 * locked with SELECT ... FOR UPDATE, so concurrent callers serialise on that
 * row and can never receive the same number. When the caller already has an
 * open transaction (e.g. issuing a receipt), allocation joins it so the number
 * and the receipt commit atomically; otherwise the service opens its own
 * short transaction with deadlock retries.
 *
 * No domain code should ever read-increment-write a counter itself.
 */
final class SequenceService
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly TenantContext $context,
    ) {}

    /**
     * Allocate the next number in a series.
     *
     * @param  string  $series  series key, e.g. "fee_receipt"
     * @param  array{prefix?: string|null, pad_length?: int}  $format  optional formatting applied on first creation
     */
    public function next(
        string $series,
        ?int $schoolId = null,
        ?int $academicYearId = null,
        array $format = [],
    ): AllocatedNumber {
        $schoolId ??= $this->context->schoolId();
        $academicYearId ??= $this->context->academicYearId();

        if ($schoolId === null || $academicYearId === null) {
            throw SequenceContextMissing::for($series);
        }

        $keys = [
            'school_id' => $schoolId,
            'academic_year_id' => $academicYearId,
            'series' => $series,
        ];

        // Make sure the cursor row exists BEFORE the locking transaction. Doing
        // the insert here (autocommit) rather than inside the lock avoids the
        // gap-lock/deadlock that an in-transaction INSERT ... IGNORE would cause
        // between concurrent allocators.
        $this->ensureCursorExists($keys, $format);

        $allocate = fn (): AllocatedNumber => $this->allocate($keys);

        // Join the caller's transaction if one is open (atomic with their write);
        // otherwise run a self-contained transaction with deadlock retries.
        if ($this->db->transactionLevel() > 0) {
            return $allocate();
        }

        return $this->db->transaction($allocate, attempts: 5);
    }

    /**
     * @param  array{school_id: int, academic_year_id: int, series: string}  $keys
     * @param  array{prefix?: string|null, pad_length?: int}  $format
     */
    private function ensureCursorExists(array $keys, array $format): void
    {
        if ($this->db->table('sequences')->where($keys)->exists()) {
            return;
        }

        // First allocation for this series: create the cursor. A concurrent peer
        // may win the race, so a duplicate-key violation is expected and benign.
        try {
            $now = Carbon::now();
            $this->db->table('sequences')->insert($keys + [
                'last_number' => 0,
                'prefix' => $format['prefix'] ?? null,
                'pad_length' => $format['pad_length'] ?? 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Peer created it first — fine, the row now exists.
        }
    }

    /**
     * @param  array{school_id: int, academic_year_id: int, series: string}  $keys
     */
    private function allocate(array $keys): AllocatedNumber
    {
        $now = Carbon::now();

        // The lock that serialises concurrent allocation. The row is guaranteed
        // to exist (ensureCursorExists), so no insert happens under the lock.
        $cursor = $this->db->table('sequences')
            ->where($keys)
            ->lockForUpdate()
            ->first();

        $number = (int) $cursor->last_number + 1;

        $this->db->table('sequences')
            ->where('id', $cursor->id)
            ->update(['last_number' => $number, 'updated_at' => $now]);

        $formatted = $this->format($number, $cursor->prefix, (int) $cursor->pad_length);

        // Append to the ledger; its UNIQUE(school,year,series,number) is the
        // final guarantee against any duplicate ever being persisted.
        $this->db->table('sequence_allocations')->insert($keys + [
            'number' => $number,
            'formatted' => $formatted,
            'allocated_at' => $now,
        ]);

        return new AllocatedNumber(
            $number,
            $formatted,
            $keys['series'],
            $keys['school_id'],
            $keys['academic_year_id'],
        );
    }

    private function format(int $number, ?string $prefix, int $padLength): string
    {
        $body = $padLength > 0
            ? str_pad((string) $number, $padLength, '0', STR_PAD_LEFT)
            : (string) $number;

        return $prefix !== null && $prefix !== ''
            ? "{$prefix}-{$body}"
            : $body;
    }
}
