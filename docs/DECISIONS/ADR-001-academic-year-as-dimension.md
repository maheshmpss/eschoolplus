# ADR-001 — Academic year is a dimension, not duplicated data

**Status:** Accepted · **Slice:** 0 · **Date:** 2026-06 (Slice 0)

## Context

The legacy system stamped a `txtYear` string (e.g. `201819`) onto ~59 tables and
scattered `current_year = 1` flags. Rows were duplicated per academic year —
master identities (students, schools) re-appeared once per year, which is the
root of legacy defects D-3 (per-year duplicate identities) and the "which year
am I in?" ambiguity. Reports and joins had to match a free-text year string.

## Decision

Model the academic year as a **single dimension table** (`academic_years`) with
one row per year and exactly one `is_current = true`. `AcademicYear::current()`
is the single source of truth (replacing every `current_year=1` flag).

- **Year-scoped facts** (attendance, marks, receipts) carry an
  `academic_year_id` FK via the `BelongsToAcademicYear` trait.
- **Master identities** (schools, users, students) are **not** duplicated per
  year — they exist once; their year-specific facts reference them.

## Consequences

- One canonical "current year"; no scattered flags to drift out of sync.
- Master data is de-duplicated; per-year history lives in fact tables.
- Migration must collapse per-year duplicate rows (done for `school_master`:
  34 → 7 in Slice 1) and map legacy `txtYear` strings to `academic_year_id`.
- A full `years_master → academic_years` load is sequenced carefully so it does
  not clash with the single `is_current` invariant (deferred in Slice 1's
  identity load; see CHANGELOG).
