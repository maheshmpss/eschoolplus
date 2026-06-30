# eSchoolPlus — Slice 2 Import Dry-Run & Reconciliation (HALT b)

**Slice:** 2 — Student Information
**Status:** ✅ **Reviewed & executed** — go-ahead given; live student import + credential
load ran and reconciled (results below). External-grant load remains presented-only.
**Command:** `php artisan students:import-legacy` (dry-run; `--live` to load)
**Source:** read-only `legacy.student_master` · **Date:** 2026-06-26

> **Why this halt exists.** CLAUDE.md halt-point 2: before any irreversible /
> real-data load, present the dry-run + reconciliation diff, get review, *then*
> load. The importer is built and tested (7 import tests green); this is the
> dry-run output against the **real** legacy data. **Nothing has been written.**

## Student import — dry-run reconciliation (real legacy data)

The dry-run output **matches the ADR-013 projection exactly**:

| Metric | Value |
| --- | --- |
| source rows (`student_master`) | **39,394** |
| rows imported | **26,097** |
| rows quarantined | **7,303** |
| rows junk-excluded | **5,994** |
| **accounted for** | **39,394** |
| **reconciles (= source)** | **YES ✓** |
| students created | **7,226** |
| enrolments created | **26,097** |
| guardians | 14,429 |
| addresses | 7,182 |
| medical | 4,685 |
| transport | 3,274 |

```
39,394 = 26,097 imported + 7,303 quarantined + 5,994 junk      ✓
26,097 clean rows → 7,226 students  (3.61 rows/student collapsed)
```

### Quarantine by reason

| reason_code | count | disposition |
| --- | --- | --- |
| `junk_empty_row` | 5,994 | junk-excluded |
| `missing_gr_number` | 7,275 | quarantine-review |
| `unresolved_school` | 28 | quarantine-review |

### Informational tags (on quarantined rows)

| tag | count | meaning |
| --- | --- | --- |
| `cross_school_ambiguous` | 5,065 | GR-less row whose `numStudentID` spans schools — human resolves (ADR-011) |
| `ambiguous_identity` | 106 | `numStudentID` maps to >1 distinct name |

Every projected number from the halt-(a) review (ADR-013) is confirmed against
live data. The importer is idempotent (re-run changes no counts) and writes
quarantine rows with full payload + reason for the school's review.

## What a `--live` run will write

- `students` (7,226), `student_enrolments` (26,097), and satellites
  (guardians/contacts/addresses/medical/transport) into the app DB.
- `academic_years` rows for each legacy `txtYear` not already present
  (`firstOrCreate` by label; never flips `is_current`).
- `etl_quarantine` rows (13,297) with reason codes + payloads; one `etl_runs` row.
- **Prerequisite:** the Slice 2 migrations must be applied to the target DB
  (the `students` tables). On the test DB they are; on the app DB they are
  pending (the live load step applies them).

## Deferred Slice-1 loads that follow (each dry-run-first)

These were built/gated in Slice 1 and execute now that `students` exists:

1. **Student credential hashing** (`username_password_student` → `student_credentials`):
   resolve legacy `student_id`/`login_name` → `students.id`, **hash** password +
   parent_password, force `must_reset` (B.1#1). Dry-run reconciliation first.
2. **External-grant load** (`externaluser_master`): map row-level button grants to
   permissions. ⚠️ **Privilege-affecting** — the `deferred_crud` actions
   (create/update/delete) are not yet in the permission catalogue; minting them is
   a halt-point-1 review. Will be presented with its own dry-run + drift proof
   (no escalation, no loss) before any grant is written.

## Decision required (HALT b) — ANSWERED

Approved. Executed:

- **Live student import:** 7,226 students + **25,962 enrolments** (26,097 clean
  rows; 135 same-student-same-year duplicates collapsed by the unique constraint)
  + 14,429 guardians / 7,182 addresses / 4,685 medical / 3,274 transport. **0
  duplicate GRs, 0 orphaned enrolments** (verified). 13,297 quarantine rows.
- **Credential load** (dry-run-first): `7,953 = 2,261 loaded + 5,692 quarantined`
  (4,185 no-student, 1,507 cross-school-ambiguous). All hashed, `must_reset=true`;
  no plaintext in any quarantine payload (verified).
- **External-grant load:** presented for review (253 permissions to mint) — **not
  written**, awaiting halt-point-1 sign-off (`…Slice2_External_Grant_Review.md`).
