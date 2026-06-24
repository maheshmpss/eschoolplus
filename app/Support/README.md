# Platform primitives (`App\Support`) — Slice 0

This namespace holds the **shared platform** every later slice consumes. These
are built once here; re-implementing one in a business slice is an
Architecture-gate failure (Master Plan E.2). Each subsystem maps to a Part C
deliverable and the non-negotiable invariants (Part B.1).

| Module | Purpose | Invariant |
| --- | --- | --- |
| [`Tenancy/`](Tenancy/README.md) | School + academic-year scoping; single source of "current year" | B.1#9 |
| [`Rbac/`](Rbac/README.md) | Roles, permissions, deny-by-default policy base | B.1#2 |
| [`Audit/`](Audit/README.md) | Structured `audit_logs` (old→new diff) + `auth_events` | B.1#10 |
| [`Sequence/`](Sequence/README.md) | Transaction-safe numbering under row lock (the D-2 fix) | B.1#6 |
| [`Money/`](Money/README.md) | Exact money value object + cast (integer minor units) | B.1#5 |
| [`Notifications/`](Notifications/README.md) | mail/sms/fcm/database dispatcher, queued, stub adapters | B.1#7 |
| [`Queue/`](Queue/README.md) | Idempotent, retry-safe job conventions | B.1#7 |
| [`Integrations/`](Integrations/) | Swappable provider adapters (SMS, FCM) — stubs in Slice 0 | B.1#3 |
| [`Etl/`](Etl/README.md) | Read-only legacy bridge, profiler, quarantine, reconciliation, mapping tooling | B.8 |
| `Observability/` | Structured logging baseline (`structured` channel) | — |

## How the request flows

1. `BindTenantContext` middleware resolves the authenticated user → sets the
   per-request `TenantContext` (school + current academic year, or "spans all
   tenants" for super-admins).
2. Tenant-owned models (`BelongsToTenant`) are auto-scoped to that school and
   stamp `school_id` on create; year-scoped facts (`BelongsToAcademicYear`)
   stamp `academic_year_id`.
3. Every write to an `Auditable` model records an old→new diff with actor +
   tenant context.
4. Authorisation is deny-by-default: a single `Gate::before` grants the
   super-admin everything; every other ability must be a permission a role
   explicitly holds.

## Definition of Done (Part C) — where each item lives

| DoD item | Proven by |
| --- | --- |
| Seeded super-admin logs in | `PlatformSeeder` + `tests/Feature/AuthLoginTest.php` |
| Authorized action writes an audit diff | `tests/Feature/AuditTest.php` |
| Sequence service passes a concurrency test | `tests/Feature/SequenceConcurrencyTest.php` (8 processes × 25) |
| Sample queued job runs via the scheduler | `HeartbeatJob` + `tests/Feature/QueueSchedulerTest.php` |
| Notification dispatcher sends through a stub adapter | `tests/Feature/NotificationDispatcherTest.php` |
| ETL harness profiles the legacy dump, emits a report | `etl:profile` + `tests/Feature/DataQualityProfilerTest.php` |

Run the whole proof: `php artisan test`.
