# ADR-002 — Gapless numbers via a locked cursor + append-only ledger

**Status:** Accepted · **Slice:** 0 · **Date:** 2026-06 (Slice 0)

## Context

Receipts, GR numbers, and invoices need **gapless, unique, per-(school, year,
series)** sequential numbers. The legacy approach (`MAX(n)+1`, or auto-increment)
is unsafe under concurrency: two cashiers can read the same max and collide, or a
rolled-back transaction can burn a number, producing gaps an auditor will
question. This is legacy defect D-2.

## Decision

`App\Support\Sequence\SequenceService` allocates numbers with:

- a **cursor row** per `(school_id, academic_year_id, series)` locked with
  `SELECT … FOR UPDATE`, so concurrent allocators serialise;
- an **append-only ledger** (`sequence_allocations`) with a `UNIQUE
  (school_id, academic_year_id, series, number)` constraint as a hard backstop;
- participation in the caller's open transaction (so the number commits or rolls
  back atomically with the receipt), with deadlock-retry when it runs alone.

## Consequences

- No duplicates, no gaps under real concurrency — proven by a **forked
  multi-process** test (`SequenceConcurrencyTest`: 8 procs × 25 → exactly 1..200).
- Allocation requires a tenant context (school + year) or explicit args; it
  throws `SequenceContextMissing` rather than guess.
- Slightly more machinery than auto-increment, justified by audit-grade
  guarantees. Every slice that mints human-facing numbers uses this service —
  never `MAX()+1`.
