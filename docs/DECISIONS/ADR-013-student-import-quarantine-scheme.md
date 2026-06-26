# ADR-013 — Student import: clean-path collapse + quarantine reason-code scheme

**Status:** Accepted (HALT-a signed off 2026-06-26) · **Slice:** 2 · **Date:** 2026-06-26

> **This ADR was the halt-(a) deliverable, now signed off.** Confirmed at review:
> identity model approved as specified (ADR-010); GR-less identifiable rows →
> **quarantine for review** (not synthetic GRs); cross-school → **split per
> school** (ADR-011); Parent/Student/External role grants → **kept deferred**
> until a guardian↔student ownership model exists. The importer is built to this
> spec; the live data load remains behind halt (b) (dry-run + reconciliation diff).

## Context

The import re-frames the legacy ETL as the product's **"import existing school
data"** onboarding feature (Path B / ADR-009 / PRODUCT_PRINCIPLES §5). It must:

- import the **clean** subset of `student_master` into the ADR-010 identity,
  collapsing per-year duplicates into one student + N enrolments;
- handle every dirty/ambiguous row **gracefully** — quarantine with a reason
  code and a report, never fabricate an identity, never silently drop (E.2);
- **reconcile**: every one of the 39,394 source rows accounted for as
  imported, quarantined, or junk-excluded.

## Live profiling (read-only, `eschoolplus_legacy`, 2026-06-26)

| Measure | Value |
| --- | --- |
| `student_master` rows | **39,394** |
| `txtGRNO` empty | 39,062 (99.2%) |
| `numGRNO` null/0 | 13,276 (33.7%) |
| `numStudentID` null/0 | 5,994 (15.2%) |
| rows missing id **and** GR **and** year **and** name | **5,994** (identical set — pure junk) |
| clean rows: school ∈ {1..6} **and** `numGRNO` > 0 | **26,097** |
| distinct clean `(numSchoolCode, numGRNO)` | **7,226** (→ 3.61 rows/student) |
| `numStudentID` spanning >1 school | 3,642 |
| `numStudentID` mapping to >1 distinct name | 81 |
| live school codes | 1,2,3,4,5,6 (and **0** = junk, 6,022 rows) |

## Decision

### Clean path — eligibility & collapse

A legacy row is **CLEAN** iff: `numSchoolCode` resolves to a known `schools` row
(via `legacy_school_code`) **AND** `numGRNO > 0`. Clean rows collapse on
**(resolved `school_id`, `numGRNO`)**:

- the **first** row for a key creates the `students` identity (demographics,
  lineage);
- **every** row for that key (including the first) creates one
  `student_enrolments` row for its resolved `academic_year_id`
  (`txtYear` → `academic_years`), carrying standard/division/roll;
- the loader is **idempotent** — students upsert on `(school_id, gr_number)`,
  enrolments upsert on `(school_id, academic_year_id, student_id)` (B.8).

Cross-school clean rows split automatically into per-school identities (ADR-011)
because `school_id` is in the key.

### Quarantine reason codes (deny-direction)

Every non-clean row is written to `etl_quarantine` (`reason_code`, `reason`,
`payload`, `record_key`) — nothing is silently dropped. Codes are evaluated in
**precedence order**; the first match wins, so each row gets exactly one code:

| # | `reason_code` | Disposition | Rule (first match wins) | Projected |
| --- | --- | --- | --- | --- |
| 1 | `junk_empty_row` | **junk-excluded** | no `numStudentID`, no `numGRNO`, no `txtYear`, no `txtStudentName` | **5,994** |
| 2 | `unresolved_school` | quarantine-review | `numSchoolCode` not a known school (incl. `0`) and row not junk | **28** |
| 3 | `missing_gr_number` | quarantine-review | known school but `numGRNO` ≤ 0 / null (no clean key) | **7,275** |
| 4 | `duplicate_gr_conflict` | quarantine-review | clean key, but a later row contradicts the established identity (different name/DOB beyond per-year variance) | 0 expected* |
| 5 | `unparseable_year` | quarantine-review | clean key but `txtYear` cannot resolve to an `academic_year` | 0 expected* |

\* *guards; counts confirmed at dry-run.*

**Informational tags** (annotated on quarantine rows, not separate dispositions,
so buckets still sum): `cross_school_ambiguous` (a `missing_gr_number` row whose
`numStudentID` spans schools — subset of the 3,642) and `ambiguous_identity` (a
quarantined row whose `numStudentID` maps to multiple names — subset of the 81).
These rows are already quarantined for the GR-less reason; the tag tells the
reviewer *why it is also identity-ambiguous*, so a human resolves it rather than
the importer guessing (ADR-011).

### Reconciliation (the acceptance gate)

```
39,394  source rows (student_master)
 = 26,097  clean-imported rows  → 7,226 students + 26,097 enrolments
 +  7,303  quarantined-for-review  (7,275 missing_gr_number + 28 unresolved_school)
 +  5,994  junk-excluded          (junk_empty_row)
```

26,097 + 7,303 + 5,994 = **39,394** ✓ — every source row accounted for. The
importer emits this as a reconciliation report (counts by reason_code) and the
Acceptance gate checks the sum equals 39,394 with zero unaccounted rows.

## Consequences

- The school sees exactly **what imported, what needs their attention (and why),
  and what was junk** — the onboarding trust story (PRODUCT_PRINCIPLES §5/§7).
- No fabricated identities, no silent drops, no cross-school auto-merge.
- Re-running the importer changes no counts (idempotent upserts; quarantine rows
  for a run-key are replaced).
- Projected numbers are from live profiling; the **dry-run** produces the
  authoritative figures, reviewed before the live load (a second, data halt).

## Open questions for review (HALT a)

1. **Known-school set.** Treat legacy `numSchoolCode` 1–6 as importable and `0`
   as junk-school (→ `unresolved_school`)? Confirm the 1–6 ↔ `schools` mapping
   matches the Slice 1 school load (34→7 collapse).
2. **`numGRNO` as the GR.** `txtGRNO` is 99% empty; we use **`numGRNO`** as the
   GR for the natural key and `txtGRNO` only as a fallback when present. Confirm.
3. **GR-less but identifiable (7,275).** Default = quarantine for review (no clean
   key). Acceptable, or should we **mint synthetic GRs** for the school to
   confirm later? (Deny-direction prefers quarantine.)
4. **Year `0`/blank on clean rows.** Measured 0 such rows, but confirm the guard:
   quarantine (`unparseable_year`) vs. assign a default year.
5. **Cross-school clean rows** split per ADR-011 (separate identity per school) —
   confirm this is the desired onboarding behaviour vs. flagging for merge.
