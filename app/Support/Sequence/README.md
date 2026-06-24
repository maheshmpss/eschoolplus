# Sequence service (the D-2 fix)

The single service that issues numbered series (receipts, bus receipts, refunds,
inventory, POs). Allocation is **transaction-safe**: the cursor row for
(school, year, series) is locked with `SELECT ... FOR UPDATE`, so concurrent
callers serialise and can never receive the same number. No domain code may
read-increment-write a counter itself (B.1#6).

## Usage

```php
// Inside the receipt transaction so number + receipt commit atomically:
DB::transaction(function () {
    $number = app(SequenceService::class)->next(
        'fee_receipt',           // series
        format: ['prefix' => 'REC', 'pad_length' => 6],
    );                            // school/year default from TenantContext
    Receipt::create([..., 'receipt_no' => $number->formatted]); // "REC-000001"
});
```

## Guarantees

- `sequences` (cursor): one row per (school, year, series), `UNIQUE(school_id,
  academic_year_id, series)`.
- `sequence_allocations` (ledger): every issued number, `UNIQUE(school_id,
  academic_year_id, series, number)` — a duplicate is physically impossible.
- **Concurrency test:** `tests/Feature/SequenceConcurrencyTest.php` forks 8
  processes allocating 25 each → exactly 1..200, no duplicates, no gaps.

**Files:** `SequenceService`, `AllocatedNumber`, `Models/Sequence`,
`Exceptions/SequenceContextMissing`.
