# Changelog

Reverse-chronological, one entry per slice / commit-group. Each entry records
**what** changed, **why**, the **invariant or blueprint finding** it addresses,
and the **test delta**. Keeping this current is part of the Definition of Done
(Master Plan A.4, item 6).

Conventions: `B.1#n` = engineering invariant; `D-n`/`S-n`/`U-n` = legacy defect
from the Blueprint; `FU-n` = cross-slice follow-up; `ADR-n` = decision record.

---

## Slice 2 — Student Information  *(branch `feature/slice-2-student-information`)*

### (pending) feat(slice-2): legacy import + deferred credential load (post-halt)
- **What:** after halt-(a) sign-off (identity model + reason codes confirmed;
  GR-less → quarantine; cross-school → split; parent/student grants deferred),
  built and ran the import + deferred loads:
  - **`students:import-legacy`** — clean-path collapse + quarantine + reconcile.
    Dry-run against real `student_master` (halt-b evidence) then the idempotent
    **live load**: `39,394 = 26,097 imported + 7,303 quarantined + 5,994 junk`,
    → **7,226 students + 25,962 enrolments** (26,097 clean rows; 135 same-student-
    same-year duplicate rows collapsed by the `(school, year, student)` unique
    constraint) + satellites (14,429 guardians, 7,182 addresses, 4,685 medical,
    3,274 transport). **0 duplicate GRs, 0 orphaned enrolments** (verified). The
    importer normalises/fits every dirty field
    (free-text blood groups → codes; junk heights clamped; `txtAddress` vs split
    columns; `mode_of_transport` vs always-zero `blBusFacility`) so one bad value
    never aborts the load.
  - **`identity:load-student-credentials`** — the deferred Slice-1 load, now
    executable: resolve legacy `numStudentID` → student, **hash** password +
    parent_password, force `must_reset`; deny-direction quarantine for
    no-student / cross-school-ambiguous / duplicate-username; plaintext never
    stored, even in quarantine payloads (B.1#1). Dry-run reconciles
    **7,953 = 2,261 loaded + 5,692 quarantined** (4,185 no-student, 1,507
    cross-school-ambiguous) — credentials resolve by `numStudentID`, which is
    many-to-many, so only unambiguous single matches load.
  - **`identity:analyze-external-grants`** (read-only) — presents the
    `externaluser_master` privilege expansion (**253 permissions to mint** for
    232 resolvable users; 87 unresolved) for review; **no grant written**
    (halt-point 1: minting permissions needs sign-off).
  - **External grants — decision (b) product-clean (ADR-014), now applied:**
    **minted the 253 product action permissions** (create×84, update×84,
    delete×84, fulfill×1) as first-class product vocabulary — DB permission count
    **200 → 453 (+253)**, all bound to **no role / no user**. Kept separate from
    the view-only Slice-1 catalogue (OQ-8 intact). **Did NOT** load the 9,159
    legacy `externaluser_master` per-user grants (`model_has_permissions` stays
    **0**); external users will get clean role-based defaults designed in-product,
    not a legacy replay. Legacy grants remain reference/quarantine only (analysis
    JSON + review doc). Frozen list `database/data/slice2_product_permissions.php`,
    accessor `ProductPermissionCatalogue`, seeder `Slice2AccessSeeder` (idempotent).
- **Why:** Slice 2 data-migration crux + the two deferred Slice-1 loads gated to
  "now that students exist"; external-grant privilege decision under Path B.
- **Addresses:** D-3 collapse; B.1#1 (credential hashing); B.1#2 (authorization
  via roles, not per-user sprawl); E.2 (quarantine, never guess); halt-points
  1 & 2. ADR-010/011/013/014.
- **Tests:** +18 (import collapse/cross-school/quarantine/reconcile/dry-run/idempotency;
  credential hashing/deny-direction/plaintext-never-stored/reconcile; product
  permission catalogue: count/naming/CRUD-shape/no-overlap/additive-idempotent mint).
- **Halts:** (b) dry-run + reconciliation diff reviewed before the live loads;
  external-grant mint **decision (b) reviewed and applied** (halt-point 1) —
  permissions minted, no per-user legacy grant loaded.

### (pending, build-to-halt-a) feat(slice-2): student identity, schema, demo-seed, field permissions
- **What:** built the Students domain (`App\Domain\Students`) up to the import
  halt point:
  - **Schema** (10 reversible migrations, utf8mb4/InnoDB): `students` (canonical
    identity — surrogate `id` + `UNIQUE(school_id, gr_number)`, nullable GR,
    school-left lifecycle, `legacy_*` lineage), `student_enrolments` (per-year
    facts: student × year × std × div × roll, collapse + roll uniqueness
    constraints, hot `(school_id, academic_year_id, std, div)` index), and focused
    `student_guardians`/`contacts`/`addresses`/`documents`/`medical`/
    `transport_assignments`, plus `student_credentials` (hash-only) and
    `student_field_permissions`. FKs everywhere (cascade on student, restrict on
    school/year).
  - **Models + factories** consuming the platform tenancy/audit concerns.
  - **Demo-seed harness** (`DemoDataGenerator` + `students:seed-demo`):
    configurable, idempotent, deterministic, tenant-scoped synthetic data at
    production scale (measured ~30k students + ~91k enrolments in ~22s); the perf
    test bed for the speed targets (ADR-012).
  - **StudentPolicy** (deny-by-default, maps to existing Slice-1 catalogue
    permissions — no new permissions minted) + **StudentFieldGate** (ports legacy
    `student_fields_user_validation` field-level edit as a refinement on RBAC).
  - **Drafted for halt-a review:** identity model (ADR-010), cross-school split
    (ADR-011), demo-seed-as-asset (ADR-012), import quarantine reason-code scheme
    + reconciliation projection (ADR-013).
- **Why:** Slice 2 objective — one canonical student identity, normalise the god
  table (Path B / ADR-009). Live profiling of `student_master` (39,394 rows)
  grounds the design: 26,097 clean rows → 7,226 identities (3.61 rows/student),
  7,303 quarantine-for-review, 5,994 junk — all reconciled.
- **Addresses:** B.1#9 (year as dimension), B.1#4 (FKs), B.1#1 (hash-only creds),
  B.1#2 (field perms refine RBAC, never replace), B.1#5 (DECIMAL income), B.1#6
  (GR via SequenceService), D-3 (per-year duplication), D-4 (float roll → int).
  ADR-010/011/012/013.
- **Tests:** +31 (schema/FK, GR uniqueness constraint, per-year & roll uniqueness,
  tenant isolation on all 10 tables, StudentPolicy authz, StudentFieldGate,
  demo-seed validity + deterministic idempotency). Suite **100 → 131**, full gate
  green (Pint, Larastan L5, Pest). Import-collapse/quarantine/reconciliation and
  the deferred credential/external-grant loads follow the two halts.
- **Halt points:** (a) identity model + quarantine reason-code scheme presented
  **before** the import load; (b) dry-run + reconciliation diff **before** the
  deferred real credential/external-grant load.

---

## Cross-cutting — Product posture

### (pending) docs: adopt product-rebuild posture (Path B) + rewrite the north star
- **What:** rewrote `docs/PRODUCT_PRINCIPLES.md` around a product north star
  (best-in-class on speed, load time, UX, usability, capability — *not* parity);
  added measurable Acceptance-gate targets (dashboard interactive <1s/<2.5s cold,
  list views <500ms p95, no N+1, `(school_id, academic_year_id, …)` index shape
  before merge, paginate-never-fully-load, queue heavy work) and an
  enforcement section tying them to the gates. Added ADR-009 recording **Path B**:
  legacy data is reference/seed not a migration target — design each domain schema
  correctly, seed clean subset + synthetic demo data, dirty legacy rows become
  import-feature test cases, ETL becomes a self-service "import existing school
  data" onboarding feature, build multi-tenant-ready (leaning SaaS, single-install
  = same code). Referenced PRODUCT_PRINCIPLES from CLAUDE.md's posture section.
- **Why:** no associated school / no live install + a product-relaunch objective,
  and the student-profiling finding (no clean legacy student key: `txtGRNO` ~99%
  empty, `numGRNO` ~34% missing & school-scoped, `numStudentID` ~15% missing &
  many-to-many, ~6k junk rows) means faithful migration would contort correct
  schemas around dirty data nobody is asking us to preserve.
- **Addresses:** product north star; supersedes the "faithful migration" stance.
  The 12 engineering invariants (B.1) remain firm — Path B relaxes fidelity to
  legacy data, never a correctness invariant. ADR-009.
- **Tests:** none (docs-only). Slices 0/1 unaffected; ADRs 001–008 stand.

---

## Slice 1 — Identity, Access & Organisation  *(branch `feature/slice-1-identity-access-org`)*

### (pending) fix(auth): login accepts email OR username
- **What:** both the web login (`Livewire\Auth\Login`) and `POST /api/v1/auth/login`
  now take a single `credential` field resolved against email **or** username (an
  email-shaped value matches the email column, otherwise username). `LoginRequest`
  and the login form updated accordingly.
- **Why:** username is the canonical credential (many users' emails migrated as
  NULL), but users with a unique email should be able to use either.
- **Addresses:** ADR-005 (reconciled to "email or username").
- **Tests:** +3 (API by-email/by-username; web by-username) — login paths proven
  for both identifiers, both surfaces.

### (pending) fix(web): root route redirects; remove stock welcome page
- **What:** `/` now redirects authenticated users to `dashboard` and guests to
  `login`; deleted the default `welcome.blade.php`.
- **Why:** no public landing page in an internal ERP; `/` should route by auth state.
- **Tests:** +1 (root redirects guest→login, authenticated→dashboard).

### (pending) feat(slice-1): API token authentication (B.5)
- **What:** `/api/v1/auth/*` on Sanctum — per-device token issuance with explicit
  expiry, refresh (rotates the presented token), logout (revokes), and `me`.
  `LoginThrottle` adds a per-`(username, ip)` lockout (5/60s → 429 + Retry-After +
  `Lockout` event) behind a coarse per-IP `throttle:login`. Username login with a
  uniform `401` (no enumeration). Login/logout/failed/lockout dispatch the auth
  events captured into `auth_events`.
- **Why:** Slice 1's required API-auth scope (B.5) — staff/mobile clients need
  tokens, lockout, and auditable auth; Slice 1 is not done without it.
- **Addresses:** B.5 (versioned API, per-device tokens, expiry, rate-limit,
  lockout); B.1#10 (structured auth events); S-1 (brute-force lockout); B.1#12
  (Form Request validation). ADR-008; builds on ADR-005 (username credential).
- **Tests:** +10 (`AuthTokenTest`: issue, per-device replace, expiry, refresh,
  logout, invalid/inactive uniform 401, lockout, structured-event capture).

### `4d00f0d` feat(slice-1): live identity load + post-load reconciliation (zero drift)
- **What:** idempotent `identity:load-slice1` loads boards (3→2, ICSE de-duped),
  designations (25), schools (34→7, per-year collapse), 252 users (+249
  `staff_profiles`), and assigns derived roles (251 + 1 no-role). New migrations:
  `boards`, `designations`, `staff_profiles`, `schools.board_id`,
  `users.email` nullable, `users.legacy_role_id`. `PostLoadVerifier` +
  `identity:verify-load` confirm **252/252 assignments match the dry-run**.
  Student-credential hasher built + gated to Slice 2; external grant schemes
  deferred. Quarantine review artifact for school sign-off.
- **Why:** execute the approved grant load after the second HALT; prove the
  migration carries no privilege drift against the actually-loaded data.
- **Addresses:** B.1#1 (no plaintext — `password_text` dropped, bcrypt carried),
  B.1#2 (authz not menu), B.8 (idempotent re-runnable loaders), D-3 (per-year
  collapse). ADR-003/004/005/006.
- **Tests:** 79 → **87** (+8: credential hasher ×3, end-to-end identity-load
  integration ×5). Pint + Larastan L5 clean.

### `9d40eb6` feat(slice-1): wire permission vocabulary + role-derivation + drift proof
- **What:** generated permission catalogue (`slice1_permission_catalogue.php`,
  193 permissions); `PermissionCatalogue`, `RolePermissionMap`, `RoleDerivation`,
  `LegacyGrantMapper`, `GrantReconciler`; `Staff` + `External User` roles;
  idempotent `Slice1AccessSeeder`; `identity:reconcile-grants` dry-run command.
- **Why:** wire the reviewed access model and *prove* (read-only, pre-load) that
  the derivation introduces no privilege drift before any write.
- **Addresses:** B.1#2 (permission-derived authz), E.2 (ambiguity halts →
  quarantine), Blueprint S-7 (kills menu-as-authorization). ADR-003/004.
- **Tests:** 55 → **79** (+24: role-derivation rules, catalogue integrity +
  idempotent seeding, privilege-drift proof).

### `b9eec98` docs(slice-1): permission catalogue + role-derivation findings (reviewed)
- **What:** `eSchoolPlus_Slice1_Permission_Catalogue.md` drafted from real legacy
  data; role-derivation findings; OQ-1…OQ-8 resolved with stakeholder sign-off.
- **Why:** HALT (a) — the permission reconciliation is reviewed before any code is
  wired (dictionary calls it "the single most labour-intensive part of Slice 1").
- **Addresses:** Definition of Ready (reviewed mapping); deny-direction policy.
- **Tests:** none (planning artifact).

### `23a3b5d` fix(etl): isolate legacy fixture onto throwaway schema (FU-1)
- **What:** the fixture installer routes to a dedicated `legacy_fixture`
  connection / `*_fixture` schema with a hard name-guard before any `DROP`; the
  `legacy` connection stays read-only.
- **Why:** make it structurally impossible for the dirty-data fixture installer to
  drop tables in the authoritative legacy dump (it had clobbered 6 once).
- **Addresses:** FU-1; read-only-legacy invariant. ADR-007.
- **Tests:** 55 green maintained (fixture/profiler tests repointed at
  `legacy_fixture`).

---

## Slice 0 — Foundation Platform & Migration Harness  *(merged to `develop`)*

### `1caac93` feat(slice-0): foundation platform & migration harness
- **What:** the shared platform every later slice consumes — Tenancy
  (`TenantContext`, `TenantScope`, `schools`/`academic_years`), RBAC
  (spatie, deny-by-default Gate, `BasePolicy`, 9 seeded roles), Audit (append-only
  `audit_logs` with old→new diff; `auth_events`), Sequence service (locked cursor
  + ledger), Money value object (integer minor units), Notifications (queued,
  channel adapters), Queue/scheduler (one authenticated cron), ETL harness
  (read-only legacy, Extractor/Transformer/Loader, data-quality profiler,
  quarantine, reconciliation), Livewire UI shell.
- **Why:** establish the primitives and invariants once so business slices build
  on them and never re-implement cross-cutting concerns.
- **Addresses:** B.1 invariants wholesale; D-1 (FKs), D-2 (sequences → ADR-002),
  S-1/S-3/S-5/S-7 (auth/secrets/authz), B.8 (idempotent seeders). ADR-001/002.
- **Tests:** 0 → **55** (tenancy, RBAC, audit, sequence concurrency [forked],
  money, notifications, queue/scheduler, ETL profiler).

### `2ae34aa` chore: ignore .env.testing and env variants (no secrets in source)
- **What / Why:** keep all env files out of version control; only `.env.example`
  documents keys. **Addresses:** B.1 (no secrets in source / S-5). **Tests:** n/a.

### `0bfef90` chore: Laravel 12 baseline (pre-Slice-0)
- **What / Why:** clean Laravel 12 skeleton before any platform work. **Tests:** n/a.
