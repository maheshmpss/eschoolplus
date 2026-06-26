# ADR-012 — The demo-seed harness is a first-class product asset

**Status:** Accepted · **Slice:** 2 · **Date:** 2026-06-26

## Context

Under Path B (ADR-009) the speed targets in `PRODUCT_PRINCIPLES.md` (dashboard
<1s warm, list/table endpoints <500ms p95, no N+1, indexed hot paths) are
**acceptance criteria**, not aspirations. They are only meaningful — and only
*assertable* — against realistic data volumes. A 3-row demo database proves
nothing about performance, N+1 behaviour, or index design.

The Blueprint measured the legacy system at tens of thousands of students across
~15 academic years. We need a dataset at that scale that is (a) coherent enough
to demo to a prospective school, (b) realistic enough to be a performance test
bed, and (c) independent of the messy legacy import.

## Decision

Build a **configurable, idempotent, tenant-scoped synthetic seeder** as a
first-class, supported part of the product — not a throwaway dev script:

- `App\Domain\Students\Demo\DemoDataGenerator` + `students:seed-demo`
  (`--schools`, `--students`, `--years`, `--base-year`, `--chunk`).
- **Scale:** populates tens of thousands of students per school across multiple
  academic years, with enrolments, guardians, contacts, addresses, medical, and
  transport — measured ~30,000 students + ~91,000 enrolments in ~22s.
- **Idempotent & deterministic:** student identities upsert on
  `(school_id, gr_number)`; each student's child rows are replaced; per-student
  generation is seeded by a stable index, so a re-run reproduces identical counts
  (B.8).
- **Tenant-correct:** every row is written with an explicit `school_id`; bulk
  inserts bypass the auto-stamp deliberately, and tenancy is asserted in tests.
- **Performance-grade writes:** chunked query-builder upserts/bulk inserts (the
  `LoadIdentityCommand` pattern), not per-row Eloquent.

It serves three roles simultaneously:

1. **Sales-demo corpus** — a believable school to show, not empty screens.
2. **Performance test bed** — the volume the Acceptance-gate speed targets are
   measured against.
3. **Synthetic counterpart to the import corpus** — coherent data to contrast
   with the deliberately-dirty legacy import fixtures.

## Consequences

- The speed targets become **testable** on real volume; query-count / latency
  assertions on hot paths have a meaningful dataset to run against.
- The seeder is **distinct from the importer** (ADR-013): the importer collapses
  and quarantines dirty legacy rows; the seeder generates clean synthetic data.
  They share the schema, not the code paths.
- Demo schools use `DEMO%02d` codes and never collide with real or imported
  tenants; re-running is safe in any environment.
- It is maintained and documented like product code (ARCHITECTURE entry, tests),
  because the speed guarantees depend on it.
