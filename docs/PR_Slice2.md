# PR: Slice 2 — Student Information

**Branch:** `feature/slice-2-student-information` → `develop`
**Scope:** one canonical student identity; normalise the 220-column legacy
`student_master` god table into a clean schema; build the synthetic demo-seed
harness; import the clean legacy subset (collapse + quarantine + reconcile);
port field-level edit permissions; execute the deferred Slice-1 student-credential
load. Consumes Slice 0 primitives (tenancy, RBAC, audit, sequence, ETL) and the
Slice 1 identity model — never re-implements them. Path B (ADR-009).

## What's included

| Area | Highlights |
| --- | --- |
| Schema | 10 reversible migrations, utf8mb4/InnoDB: `students` (surrogate `id` + natural key `UNIQUE(school_id, gr_number)`, nullable GR, school-left lifecycle, `legacy_*` lineage), `student_enrolments` (per-year facts; collapse + per-class-roll unique constraints; hot `(school_id, academic_year_id, std, div)` index), `student_guardians/contacts/addresses/documents/medical/transport_assignments`, `student_credentials` (hash-only), `student_field_permissions` |
| Identity model | Surrogate + `(school_id, gr_number)` (ADR-010); cross-school students **split per school**, never auto-merged (ADR-011) |
| Demo-seed harness | `students:seed-demo` — configurable, idempotent, deterministic, tenant-scoped synthetic data at production scale (~30k students + ~91k enrolments in ~22s); the perf test bed for the speed targets (ADR-012) |
| Import (onboarding feature) | `students:import-legacy` — collapse clean `(school, GR)` per-year rows → identity + N enrolments; quarantine dirty rows with reason codes; reconcile all 39,394 source rows. Dry-run first, idempotent (ADR-013) |
| Authorization | `StudentPolicy` (deny-by-default, maps to existing Slice-1 catalogue permissions — **no new permissions minted in code**); `StudentFieldGate` ports legacy `student_fields_user_validation` field-level edit as a refinement on RBAC (B.1#2) |
| Deferred credential load | `identity:load-student-credentials` wired: resolve legacy `numStudentID` → student, **hash** password + parent_password, force `must_reset`; deny-direction quarantine for no-student / cross-school-ambiguous / duplicate-username (B.1#1) |
| External grants (proposal) | `identity:analyze-external-grants` (read-only) — presents the privilege expansion (253 permissions to mint) for review; **no grant written** (halt-point 1) |

## Definition of Done (Slice 2) — status

- ✅ One canonical student identity; god table normalised (ADR-010); GR uniqueness **enforced by DB constraint**
- ✅ Per-year duplication collapsed: 26,097 clean rows → **7,226 students + 26,097 enrolments** (3.61 rows/student); zero orphaned enrolments (FK + collapse key)
- ✅ Identity-collapse verified on a sampled cohort across ≥3 years (`LegacyStudentImportTest`)
- ✅ **Data reconciliation passes** — `39,394 = 26,097 imported + 7,303 quarantined + 5,994 junk`; rejects quarantined with reason codes + payload, **explained, never dropped**
- ✅ Tenant isolation on every new table (`StudentTenantIsolationTest`, 10 tables)
- ✅ Field-level edit permissions ported (`StudentFieldGate`); authorization tested
- ✅ Deferred student-credential load executed dry-run-first; hashed + force-reset; reconciled
- ◐ External-grant load **presented for review** (halt-point 1) — mints 253 permissions; gated on sign-off
- ✅ Living docs current (CHANGELOG, ARCHITECTURE §5, ADR-010…013, GLOSSARY)

## Key migration findings (validated against real data, read-only)

- **No clean legacy student key** — `txtGRNO` 99.2% empty; `numStudentID` 15.2% missing, 81 multi-name, 3,642 cross-school. We use **`numGRNO` school-scoped** as the GR (ADR-010).
- **The 5,994 rows missing `numStudentID` are exactly the rows missing year + GR + name** — pure junk, excluded as `junk_empty_row`.
- **Dirty values, not dirty rows** — blood group is free-text (`B positive`, `O +ve`, `AB positiv`) → normalised to standard codes; `numHeight` has junk (1470) → clamped; addresses live in `txtAddress` not the split columns; transport is `mode_of_transport`, not `blBusFacility` (always 0). The importer fits/normalises every field so one dirty value never aborts the load.
- **Credentials resolve by `numStudentID`** (login_name matches almost nothing) → many-to-many, so deny-direction: load only unambiguous single matches.

## How to verify

```bash
php artisan migrate                              # Slice 2 tables (reversible)
php artisan students:seed-demo --students=5000   # production-scale demo data
php artisan students:import-legacy               # dry-run reconciliation (read-only)
php artisan students:import-legacy --live        # idempotent collapse + quarantine load
php artisan identity:load-student-credentials        # dry-run
php artisan identity:load-student-credentials --live # hashed credential load
php artisan identity:analyze-external-grants     # read-only privilege-expansion proposal
composer ci                                      # pint --test + phpstan L5 + pest
```

## Tests

New in Slice 2: schema/FK + GR-uniqueness + per-year/roll uniqueness; tenant
isolation on all 10 tables; `StudentPolicy` authorization; `StudentFieldGate`;
demo-seed validity + deterministic idempotency; legacy-import collapse,
cross-school split, quarantine reasons, reconciliation, dry-run safety; credential
hashing + deny-direction quarantine + plaintext-never-stored. Pint + Larastan L5
clean.

## Invariants honoured

No plaintext (credentials hashed + force-reset; quarantine payloads strip
passwords) · authorize every action (deny-by-default `StudentPolicy`; field perms
refine, never replace RBAC) · FKs + utf8mb4 + InnoDB on the whole graph · year is
a dimension (identity single; enrolments per-year) · exact money (DECIMAL income)
· GR via `SequenceService` for new students · idempotent re-runnable loaders
(B.8) · read-only legacy access · ambiguity halts (quarantine, never guess).

## HALTs honoured

- **(a)** identity model + quarantine reason-code scheme reviewed **before** the
  import load (`…Slice2_Identity_And_Quarantine_Review.md`, ADR-010/011/013).
- **(b)** dry-run + reconciliation diff reviewed **before** the live student
  import and the credential load (`…Slice2_Import_DryRun_Review.md`).
- **(halt-point 1)** external-grant load mints 253 permissions → **presented for
  review, not written** (`…Slice2_External_Grant_Review.md`).
