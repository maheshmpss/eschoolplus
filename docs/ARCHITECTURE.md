# Architecture — how the system actually works

The living reference for how eSchoolPlus is built. Updated at every slice's
Definition of Done. When something breaks or a decision is questioned, start
here, then follow the links to the relevant ADR or planning doc.

- **What & why (vision):** `eSchoolPlus_Modernization_Blueprint.md`
- **Plan & governance:** `eSchoolPlus_Master_Implementation_Plan.md`
- **Decisions:** `DECISIONS/` (ADRs) · **Vocabulary:** `GLOSSARY.md` · **History:** `CHANGELOG.md`

## 1. Stack & ground rules

- **Laravel 12 / PHP 8.x**, MySQL 8 (utf8mb4, InnoDB), Redis + Horizon, Livewire 4,
  Tailwind 4. Pest 3 tests, Pint, Larastan **level 5**.
- Every file: `declare(strict_types=1)`, `final` where applicable, constructor
  property promotion, rich docblocks referencing invariants.
- **PSR-4:** `App\` → `app/`. Platform primitives under `App\Support\<Domain>`;
  business slices under `App\Domain\<Domain>`. Domain code **consumes** the
  Support primitives and must never re-implement them (an Architecture-gate fail).

## 2. Module map

```
app/
├── Support/                 # Part C — shared platform primitives (cross-cutting)
│   ├── Tenancy/             # school + academic-year scoping
│   ├── Rbac/                # roles, permissions, policies, deny-by-default Gate
│   ├── Audit/               # append-only audit + auth events
│   ├── Sequence/            # gapless per-(school,year,series) numbers
│   ├── Money/               # integer-minor-unit value object
│   ├── Notifications/       # queued multi-channel dispatch behind interfaces
│   ├── Queue/               # PlatformJob base (idempotent/retry/dead-letter)
│   ├── Integrations/        # Sms / Fcm / Mail adapter interfaces + stubs
│   ├── Observability/       # request/scope middleware
│   └── Etl/                 # read-only legacy → app migration harness
└── Domain/                  # business slices (one folder per bounded context)
    ├── Identity/            # Slice 1 — identity, access & organisation
    │   ├── Access/          # permission catalogue, role derivation, reconciliation
    │   ├── Auth/            # API token auth (issuance, lockout, HTTP surface)
    │   └── Etl/             # identity load + post-load verification commands
    └── Students/            # Slice 2 — student information
        ├── Models/          # Student + enrolment + guardians/contacts/addresses/…
        ├── Access/          # StudentFieldGate (field-level edit refinement on RBAC)
        ├── Policies/        # StudentPolicy (deny-by-default)
        ├── Demo/            # production-scale synthetic seeder (ADR-012)
        └── Etl/             # legacy student import (clean-path collapse + quarantine)
```

Business models live in `App\Models` (e.g. `User`); tenant/org models live with
their primitive (`App\Support\Tenancy\Models\{School,AcademicYear}`).

## 3. Shared platform primitives (`App\Support`)

### Tenancy — *which school & year am I operating in?*
- `TenantContext` (singleton): the one source of the active school + year.
  `spanAllTenants()` for super-admin/console; `shouldScope()` gates the scope.
- `Scopes\TenantScope` (global scope) + `Concerns\BelongsToTenant`: auto-stamps
  `school_id` on create and constrains reads to the active school.
- `Concerns\BelongsToAcademicYear`: for **year-scoped facts** only — master
  identities are *not* duplicated per year (ADR-001).
- `Middleware\BindTenantContext`: binds context per web request from the user.
- `Models\{School, AcademicYear}`; `AcademicYear::current()` is the single source
  of "current year".

### RBAC — *deny by default*
- spatie/laravel-permission. `Rbac\Roles` + `Rbac\Permissions` are the vocabulary;
  permission strings are `<area>.<resource>.<action>`.
- `Gate::before` grants Super Admin everything; **everything else is denied unless
  a policy grants it** (`Policies\BasePolicy::permits` → `is_active && can()`).
- UI/menu is *derived from* permissions, never the reverse (B.1#2; kills S-7).
- Slice 1 extends this with the domain `Access` module (see §4).

### Audit — *who changed what*
- `Concerns\Auditable` + `Observers\AuditObserver`: every create/update/delete on
  an audited model writes an append-only `audit_logs` row with an old→new JSON
  diff. `auth_events` records structured login/logout via `AuthEventSubscriber`.

### Sequence — *gapless numbers* (ADR-002)
- `SequenceService::next(series, school, year, format)` → `AllocatedNumber`.
  Locked cursor row + append-only `sequence_allocations` ledger with a unique
  constraint. Joins the caller's transaction. Never `MAX()+1`.

### Money, Notifications, Queue, Integrations
- **Money:** value object + cast, integer minor units, never float.
- **Notifications:** mail/sms/fcm/database channels behind interfaces; **every
  send is queued**; providers are stub adapters until real creds land.
- **Queue:** `PlatformJob` base (idempotent, retry-safe, dead-letter); one
  authenticated system cron — no public cron endpoint.
- **Integrations:** provider SDKs sit behind `Sms`/`Fcm`/`Mail` interfaces; domain
  code never references a provider SDK directly.

### ETL harness — *read-only legacy → app* (ADR-007)
- `legacy` connection = SELECT-only, read-only PDO, never written.
  `legacy_fixture` = throwaway `*_fixture` schema for the dirty test fixture; the
  installer hard-stops on any non-`*_fixture` target.
- `AbstractExtractor` (chunked lazy reads) → `AbstractTransformer` (`cleanText`,
  `parseDate`, …; throw `RejectRecord` to quarantine) → `AbstractLoader`
  (idempotent upsert on a unique key — the **only** sanctioned migrated-data
  write path). `EtlPipeline::run()` tracks read/loaded/quarantined per `run_key`.
- `Profiling\DataQualityProfiler`, `Reconciliation\ReconciliationReporter`,
  `Mapping\*` scaffolding, `Console\*` commands.

## 4. Slice 1 — Identity domain (`App\Domain\Identity`)

### Access — the permission model
- `PermissionCatalogue`: 193 permissions loaded from the reviewed, generated
  `database/data/slice1_permission_catalogue.php` (keyed by legacy `submenu_id`).
  Static, so the app never reaches into legacy at runtime.
- `RolePermissionMap`: domain role → permissions, layered additively on the
  platform grants. School Admin = full domain surface; Teacher/Coordinator/Store
  curated; Accounts/Admission/Staff/External empty (OQ-5/3/4).
- `RoleDerivation` → `DerivedRole`: derives a role from the four legacy signals,
  **deny-direction** — no auto Super Admin, ambiguous cases quarantine (ADR-004).
- `LegacyGrantMapper` + `GrantReconciler`: translate the legacy grant schemes to
  permissions and produce the **privilege-drift proof** (no loss, no escalation,
  buckets enumerated). `Console\ReconcileGrantsCommand` = dry-run, read-only.

### Etl — the load
- `Console\LoadIdentityCommand` (`identity:load-slice1`): idempotent load of
  boards → designations → schools → users (+ `staff_profiles`) → role assignment.
- `PostLoadVerifier` + `Console\VerifyLoadCommand`: confirm every loaded
  assignment matches the dry-run (252/252, zero drift).
- `StudentCredentialLoader` + gated `LoadStudentCredentialsCommand`: hash student
  credentials with forced reset — **built now, load gated to Slice 2**.
- `LegacyValueCleaner`: exposes the ETL clean/parse helpers to the loader.

### Auth — API token authentication (ADR-008)
- `/api/v1/auth/*` (`routes/api.php`): login (per-device token + expiry), refresh
  (rotates), logout (revokes), me. Thin `Http\Controllers\AuthController` over an
  `IssueDeviceToken` action; `Http\Requests\LoginRequest` validates.
- `LoginThrottle`: per-`(username, ip)` lockout (429 + `Lockout` event) behind a
  coarse per-IP `throttle:login` limiter (`bootstrap/app.php`).
- Username login with a uniform `401` (no enumeration); login/logout/failed/
  lockout flow through the framework auth events into `auth_events` via the
  Slice-0 `AuthEventSubscriber`. Config in `config/auth.php` (`api.*`).

## 5. Slice 2 — Students domain (`App\Domain\Students`)

The canonical student identity and its normalised satellites — the legacy
220-column `student_master` god table done correctly (ADR-010, ADR-009 Path B).

### Schema — identity + year-scoped facts
- `students` — one identity per school. Surrogate `id`; natural key
  `UNIQUE (school_id, gr_number)` (GR uniqueness by constraint); `gr_number`
  nullable (multiple NULLs allowed). School-left lifecycle on `status`/`left_on`.
  `legacy_*` trace columns for import lineage. Tenant-scoped, audited, soft-deletes.
- `student_enrolments` — one row per student × **academic_year** × standard ×
  division × roll (B.1#9). `UNIQUE (school_id, academic_year_id, student_id)` is
  the collapse target; `UNIQUE (…, standard, division, roll_number)` enforces
  per-class roll uniqueness; composite `(school_id, academic_year_id, standard,
  division)` index serves the hot class-list read (<500ms target — measured 2.3ms
  at 91k rows).
- Focused satellites: `student_guardians`, `student_contacts`, `student_addresses`,
  `student_documents`, `student_medical` (1:1), `student_transport_assignments`
  (year-scoped). All tenant-scoped with FKs (cascade on student delete, restrict
  on school delete).
- `student_credentials` — hash-only student/parent portal creds (B.1#1); target of
  the Slice-1 deferred credential load.
- `student_field_permissions` — per-user/year JSON view/edit field lists.

### Access — RBAC + field-level refinement
- `Policies\StudentPolicy` (deny-by-default) maps view/update/transfer/print/export
  to **existing** Slice-1 catalogue permissions (`students.studentmaster.*`,
  `students.grno.edit`) — this slice mints no new permissions.
- `Access\StudentFieldGate` ports the legacy `student_fields_user_validation`: a
  user already authorised by the policy is *further* narrowed to specific student
  fields. Default-open (no row = RBAC alone governs); the gate only governs an
  allow-listed field surface (never credentials/lineage/tenant keys).

### Demo — production-scale seeder (ADR-012)
- `Demo\DemoDataGenerator` + `students:seed-demo`: configurable, idempotent,
  deterministic, tenant-scoped synthetic data at tens-of-thousands scale (the
  perf test bed for the PRODUCT_PRINCIPLES speed targets). Chunked bulk
  upserts/inserts; ~30k students + ~91k enrolments in ~22s.

### Etl — legacy import (clean-path collapse + quarantine) — *gated*
- Re-frames the ETL harness as the "import existing school data" onboarding
  feature: collapse clean `(school, GR)` rows → identity + enrolments; quarantine
  dirty rows with reason codes; reconcile all 39,394 source rows (ADR-013). Built
  after the halt-(a) review of the identity model + reason-code scheme.

## 7. Data flow & boundaries

```
  legacy DB (read-only)  ──extract──▶  Transform/derive ──upsert──▶  app DB
   (eschoolplus_legacy)                (RoleDerivation,              (eschoolplus)
                                        LegacyGrantMapper)                │
                                                                          ▼
  request ─▶ BindTenantContext ─▶ TenantScope (visibility) ─▶ Policy/Gate (authz) ─▶ action
```

- **Visibility** (which rows) and **authorization** (which actions) are separate:
  `TenantScope` filters by `school_id`; the deny-by-default Gate/policies decide
  what you may do. Never conflate them.
- Migration writes flow **one way** (legacy → app) and only through idempotent
  upserts (B.8). Re-running a loader is always safe.

## 8. Testing & gates

- `composer ci` = `pint --test` + `phpstan` (L5) + `pest`. Current suite: **144
  tests / 660 assertions**.
- Tests run on **real MySQL 8** (the sequence concurrency test needs genuine row
  locks; the migration proofs read the real legacy DB read-only, skipping if
  unreachable).
- Every PR passes the **five blocking gates** (Architecture · Code · Schema ·
  Security · Acceptance — Master Plan A.2) and the **Definition of Done** (A.4),
  which now includes keeping these living docs current.

## 9. Change log of this document

- 2026-06-25 — created at Slice 1 DoD; documents Support primitives + the
  Identity domain.
- 2026-06-26 — Slice 2 (build to halt-a): added the Students domain (§5) — schema,
  StudentPolicy + StudentFieldGate, demo-seed harness (ADR-012); import ETL gated
  on the halt-(a) review of the identity model (ADR-010/011) + quarantine scheme
  (ADR-013).
