# ADR-009 — Product-rebuild posture (Path B): legacy data is reference, not a migration target

**Status:** Accepted · **Slice:** cross-cutting · **Date:** 2026-06-26

## Context

eSchoolPlus began as a faithful Laravel 12 modernization of a legacy PHP
school-ERP, framed as a client migration. Two things have changed that framing:

- **There is no associated school and no live install.** No production system is
  cutting over; no school is depending on like-for-like behaviour on a date. The
  original "legacy is the source of truth until cutover" constraint has no real
  counterpart to be faithful *to*.
- **The objective is a product relaunch we own** — best-in-class on speed, load
  time, UX, usability, and capability (see `PRODUCT_PRINCIPLES.md`) — not a
  reproduction commissioned by a customer.

The deciding technical evidence is the **student-profiling finding**: the legacy
data has **no clean student key** to migrate against. `txtGRNO` is ~99% empty;
`numGRNO` is ~34% missing and only unique *within a school*; `numStudentID` is
~15% missing and resolves **many-to-many**; and there are ~6k junk rows. A
faithful migration would force the new schema to inherit this ambiguity (compound
nullable keys, school-scoped uniqueness hacks, dedup-by-guesswork) — contorting a
correct design around dirty columns, in service of fidelity to data **no school
is asking us to preserve**.

We considered two paths:

- **Path A — faithful migration.** Treat legacy rows as the target; shape the new
  schema so every legacy row round-trips. Pays the contortion cost above for a
  fidelity guarantee nobody is buying.
- **Path B — product rebuild.** Treat legacy data as reference/seed; design each
  schema correctly; use the dirty rows to harden an import feature.

## Decision

**Adopt Path B.**

1. **Legacy data is reference and seed, not a migration target.** We are not
   obligated to round-trip legacy rows or match legacy structure.
2. **Design each domain schema correctly** for the new product. We do **not**
   contort the model around dirty legacy columns — e.g. we define a clean,
   single student identity rather than inheriting the `txtGRNO`/`numGRNO`/
   `numStudentID` ambiguity.
3. **Seed with the clean subset + synthetic demo data**, so dev/demo
   environments are realistic and coherent.
4. **The dirty legacy rows become test cases for the import feature.** Every junk
   row, missing key, and many-to-many tangle is a fixture that proves the importer
   profiles, quarantines, and reconciles correctly.
5. **The ETL harness becomes a product "import existing school data" onboarding
   feature** — a guided, self-service surface (profile → dry-run → quarantine →
   reconcile), not a back-office script run once by an engineer.
6. **Build multi-tenant-ready, leaning SaaS** — single-install and SaaS are the
   **same code**, config-differentiated; single-install must remain a one-tenant
   case of the multi-tenant product, never a divergent fork.

## Consequences

- **The engineering invariants remain firm.** Path B relaxes **fidelity to legacy
  data** — nothing else. It never relaxes a correctness invariant: hashed
  credentials, authorization on every action, exact money, transaction-safe
  sequences, DB-enforced referential integrity, structured audit, year-as-a-
  dimension, utf8mb4/InnoDB, CSRF + validation (CLAUDE.md / Master Plan B.1) all
  stand unchanged. If anything, designing schemas correctly makes them *easier* to
  uphold.
- **Reconciliation reframes.** Reconciliation no longer proves "new == legacy";
  it proves the **import feature** is correct — clean rows imported, dirty rows
  quarantined and explained, lineage (`legacy_*` keys) preserved for the school's
  confidence in their own import.
- **Acceptance criteria change.** "Matches the old system" is removed as an
  acceptance criterion; the measurable speed/UX targets in
  `PRODUCT_PRINCIPLES.md` take its place.
- **Slices 0 and 1 are unaffected.** Slice 0 (platform/harness) and Slice 1
  (identity, access, organisation) were already designed as clean schemas with
  idempotent, reconciled loads and deny-direction quarantine — exactly what Path B
  prescribes. Their ETL work simply *becomes* the first instances of the import
  feature. No rework is required; ADRs 001–008 stand.
- **Schema work is freed.** Domain schemas are designed for correctness and
  performance (the `(school_id, academic_year_id, …)` index shape) without
  back-pressure from legacy column quirks.

Supersedes the "faithful migration over clever migration" stance previously
stated in `PRODUCT_PRINCIPLES.md` (now rewritten around the product north star).
