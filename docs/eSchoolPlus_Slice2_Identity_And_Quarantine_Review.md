# eSchoolPlus — Slice 2 Identity Model & Quarantine Review (HALT a)

**Slice:** 2 — Student Information
**Status:** 🟡 **Awaiting review — import load is gated on sign-off of this document**
**Companion ADRs:** [ADR-010](DECISIONS/ADR-010-student-identity-model.md) ·
[ADR-011](DECISIONS/ADR-011-cross-school-student-split.md) ·
[ADR-013](DECISIONS/ADR-013-student-import-quarantine-scheme.md)

> **Why this halt exists.** CLAUDE.md halt-point: before privilege-/identity-
> shaping decisions and any irreversible load, stop and present the evidence. The
> schema, identity model, demo seeder, policies and field-permission port are
> **built and tested**; the legacy **import load is not run** until the identity
> model and the quarantine reason-code scheme below are signed off. A second halt
> (b) follows for the live data load (dry-run + reconciliation diff first).

---

## 1. What is already built (no review needed — FYI)

- 10 reversible migrations (students + enrolments + 6 satellites + credentials +
  field permissions); FKs, utf8mb4/InnoDB, hot-shape composite indexes.
- Eloquent models + factories; `StudentPolicy` (deny-by-default, existing
  permissions only); `StudentFieldGate` (legacy field-permission port).
- Production-scale demo seeder (`students:seed-demo`) — idempotent, deterministic.
- 31 new tests (schema/FK, GR uniqueness, tenant isolation ×10 tables, policy,
  field gate, demo seed). Full gate green (Pint, Larastan L5, Pest: 131 tests).

## 2. Decision under review #1 — the student identity model (ADR-010)

**Proposal:** `students` keyed by a surrogate `id`, with a natural/business key
**`UNIQUE (school_id, gr_number)`**, `gr_number` nullable. The import collapses
legacy per-year rows on **(resolved `school_id`, `numGRNO`)** into one identity +
N `student_enrolments`.

**Why not the legacy keys** (live profiling, `eschoolplus_legacy`, 2026-06-26):

| Candidate | Quality | Verdict |
| --- | --- | --- |
| `txtGRNO` | 99.2% empty | unusable |
| `numStudentID` | 15.2% missing; 81 IDs → multiple names; 3,642 IDs span schools | too dirty to be identity |
| `numGRNO` | 33.7% missing, but **school-scoped & stable for the 66% present** | **use as GR** |

Result: **26,097 clean rows collapse to 7,226 student identities (3.61 rows/
student)** — exactly the per-year duplication to eliminate (D-3, B.1#9).

## 3. Decision under review #2 — cross-school students (ADR-011)

3,642 `numStudentID`s appear under more than one school. **Proposal: split into a
separate identity per school; never auto-merge on dirty data.** A wrong split is
cheaply re-linked later; a wrong merge entangles two children's records
irreversibly (deny-direction). With `(school_id, gr_number)`, clean cross-school
rows split automatically. GR-less cross-school rows are quarantined, not guessed.

## 4. Decision under review #3 — the quarantine reason-code scheme (ADR-013)

Every non-clean row → `etl_quarantine` with one reason code (precedence order;
nothing silently dropped):

| `reason_code` | Disposition | Projected rows |
| --- | --- | --- |
| `junk_empty_row` | junk-excluded | **5,994** |
| `unresolved_school` | quarantine-review | **28** |
| `missing_gr_number` | quarantine-review | **7,275** |
| `duplicate_gr_conflict` | quarantine-review | 0 expected (guard) |
| `unparseable_year` | quarantine-review | 0 expected (guard) |

Informational tags on quarantined rows (not separate buckets):
`cross_school_ambiguous`, `ambiguous_identity`.

### Reconciliation (all 39,394 source rows accounted for)

```
39,394 = 26,097 clean-imported (→ 7,226 students + 26,097 enrolments)
        +  7,303 quarantined-for-review (7,275 missing_gr_number + 28 unresolved_school)
        +  5,994 junk-excluded (junk_empty_row)
```

26,097 + 7,303 + 5,994 = **39,394 ✓**

## 5. Open questions — please confirm before the load

1. **Known-school set:** import legacy `numSchoolCode` **1–6**, treat **0** as
   junk-school. Confirm 1–6 ↔ `schools` matches the Slice-1 (34→7) load.
2. **`numGRNO` is the GR** (since `txtGRNO` is 99% empty). Confirm.
3. **GR-less-but-identifiable (7,275):** default = **quarantine for review** (no
   clean key). Acceptable, or mint synthetic GRs for later confirmation?
   *(Recommendation: quarantine — deny-direction.)*
4. **Cross-school clean rows:** split per-school (ADR-011). Confirm vs. flag-for-
   merge.
5. **Parent/Student/External role grants & portal access:** deliberately **not
   wired** in this build — a blanket `students.view` to a Parent role would expose
   *all* students (no guardian↔student ownership model exists yet). Confirm this
   stays deferred until an ownership model is designed (deny-direction).

## 6. What happens after sign-off

1. Build the import ETL (extractor/transformer/loader) implementing §2–4.
2. **Dry-run** against the live legacy DB → produce the authoritative
   reconciliation + quarantine report (HALT **b** evidence).
3. Review the dry-run diff, then run the idempotent live import.
4. Execute the deferred Slice-1 loads (student credentials hashing; external
   grants) behind the same dry-run-first discipline.
5. Reconcile, finalise `PR_Slice2.md`, mark the field-mapping dictionary
   "migrated + reconciled".
