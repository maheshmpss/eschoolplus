# PR: Slice 0 — Foundation Platform & Migration Harness

**Branch:** `feature/slice-0-foundation` → `develop`
**Scope:** the shared platform every later slice consumes (Master Plan Part C). No business features.

## What's included

| Subsystem | Highlights |
| --- | --- |
| Tenancy + academic year | `schools`/`academic_years`, `TenantContext` (single source of "current year"), global `TenantScope`, `BelongsToTenant`/`BelongsToAcademicYear` |
| RBAC | spatie/laravel-permission, **deny-by-default** Gate + super-admin before-check, `BasePolicy`, seeded 9-role set, idempotent `RbacSeeder` |
| Audit | append-only `audit_logs` with **old→new JSON diff** (Auditable trait/observer); structured `auth_events` |
| Sequence service (D-2) | row-locked cursor + unique `(school_id, academic_year_id, series, number)` ledger; **forked multi-process concurrency test** |
| Money | value object + cast, integer minor units, no float |
| Notifications | mail/sms/fcm/database channels behind interfaces, **every send queued**, stub provider adapters |
| Queue/scheduler | `PlatformJob` (idempotent/retry-safe/dead-letter), **one authenticated system cron** (no public cron) |
| ETL harness | read-only legacy connection, Extractor/Transformer/Loader, **data-quality profiler**, quarantine, reconciliation reporter, field-mapping tooling |
| UI shell | Tailwind 4 design tokens, Livewire login + dashboard, permission-derived nav |
| Tooling | MySQL 8 utf8mb4/InnoDB, Redis/Horizon, Pest (55 tests), Pint, Larastan L5, GitHub Actions CI, module READMEs |

## Definition of Done (Part C) — all met

- ✅ Seeded super-admin logs in — `AuthLoginTest`
- ✅ Authorized action writes an audit diff — `AuditTest` (+ verified live)
- ✅ Sequence service passes the concurrency test — `SequenceConcurrencyTest` (8 procs × 25 → 1..200, no dup/gap)
- ✅ Sample queued job runs via the scheduler — `QueueSchedulerTest` (+ verified live: cron→scheduler→queue→worker)
- ✅ Notification dispatcher sends through a stub adapter — `NotificationDispatcherTest`
- ✅ ETL harness profiles the legacy dump, emits a report — `DataQualityProfilerTest` + `etl:profile`

## Invariants (Part B.1) honoured

No plaintext credentials · authorize every action (deny-by-default) · no secrets in source
(`.env` only; `.env.example` documents keys) · FKs + utf8mb4 + InnoDB · DATE/DECIMAL, exact money ·
transaction-safe sequences · all slow work queued · no public cron · academic year is a dimension ·
structured audit · CSRF on.

## How to verify

```bash
composer install && cp .env.example .env && php artisan key:generate
php artisan migrate --seed
php artisan etl:install-legacy-sample && php artisan etl:profile
composer ci    # pint --test + phpstan L5 + pest (55 tests)
```

## Open questions (none block Slice 0)

Slice 0 carries no business-rule ambiguity (Master Plan "Next action" §3). Open-Q2 (tenancy model)
is implemented as the recommended **single-DB multi-tenant**, centralised in `TenantContext`/`TenantScope`
so a later switch to schema-per-tenant changes only those classes. Q1–Q9 remain open for their
dependent slices per Part F.1.

## Notes for reviewers

- The legacy connection (`legacy`) uses a **SELECT-only** DB user; a separate `legacy_seed` connection
  (dev/test only) builds the sample fixture. Read-only is enforced at both config and DB-grant level.
- Tests run on real MySQL 8 (not SQLite) because the concurrency test needs genuine row locks and
  forked workers sharing one database.
