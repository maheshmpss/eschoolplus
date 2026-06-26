# ADR-010 — Student identity: surrogate `id` + natural key `(school_id, gr_number)`

**Status:** Accepted · **Slice:** 2 · **Date:** 2026-06-26

## Context

Slice 2 must define one canonical student identity and collapse the legacy
per-year `student_master` god table (220 columns, 39,394 rows) into it. The
legacy data has **no clean cross-year/cross-school key** (profiled live against
`eschoolplus_legacy`, 2026-06-26):

| Candidate key | Quality (measured) |
| --- | --- |
| `txtGRNO` (varchar) | **99.2% empty** (39,062 / 39,394) — unusable |
| `numGRNO` (int) | **33.7% missing** (13,276 null/0); unique only *within a school* |
| `numStudentID` (int) | **15.2% missing** (5,994 null/0); **many-to-many** — 81 IDs map to >1 distinct name; 3,642 IDs appear under >1 school |
| `numAutStudentID` | per-row autonumber, not a student identity |

Under Path B (ADR-009) we are **not** obligated to inherit this ambiguity. We
design the correct identity and import the clean subset into it.

A key empirical finding: the **5,994 rows missing `numStudentID` are exactly the
rows that are also missing year, GR, and name** — wholly-empty junk, not students.
And among rows with a valid school-scoped GR, there are **26,097 rows collapsing
to 7,226 distinct `(numSchoolCode, numGRNO)` identities — 3.61 rows per student**,
which *is* the legacy per-year duplication the Blueprint measured.

## Decision

The `students` table uses a **surrogate `id` primary key** plus a **natural key
`UNIQUE (school_id, gr_number)`** (constraint `students_school_gr_unique`):

1. **Surrogate `id`** is the FK target for every child/fact table — stable,
   opaque, never re-used, independent of GR churn.
2. **`(school_id, gr_number)` is the natural/business key** and the **collapse
   key** for the clean import: per-year legacy rows with the same school + GR
   become **one** `students` row + **N** `student_enrolments` (B.1#9 — year is a
   dimension, identity is single).
3. **`gr_number` is nullable.** A student can exist before a GR is allocated
   (admissions hand-off, Slice 3) and GR-less legacy rows quarantine rather than
   fabricate a key. MySQL treats NULLs as distinct in a unique index, so multiple
   GR-less students never collide.
4. **GR allocation** for new students goes through the platform `SequenceService`
   (B.1#6), prefixed by `schools.code_prefix` — never `MAX()+1`.
5. **Lineage** (`legacy_student_id`, `legacy_gr_number`, `legacy_school_code`,
   `legacy_row_id`) is preserved for the school's confidence in their own import
   (Path B), not as a fidelity contract; droppable post-onboarding.
6. **Standard/division are stored as labels** on `student_enrolments` until the
   Slice 3 masters land (slice ordering 2 → 3); Slice 3 adds nullable
   `standard_id`/`division_id` FKs and backfills.

## Consequences

- **GR uniqueness is enforced by the database** (acceptance-gate requirement),
  not by application code.
- **The clean import collapses 26,097 rows → 7,226 students + 26,097 enrolments**
  with no guesswork; the collapse key is a real constraint, so re-running the
  importer is idempotent (upsert on `(school_id, gr_number)`).
- **Cross-school students split automatically** because `school_id` is part of
  the key — see ADR-011.
- **GR-less and junk rows cannot enter** `students` accidentally; they route to
  quarantine with reason codes (ADR-013).
- The model does **not** reproduce the 220-column god table — demographics are
  lean on `students`; guardians/contacts/addresses/documents/medical/transport
  are normalised into focused tables.
