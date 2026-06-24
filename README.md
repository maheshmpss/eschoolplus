# eSchoolPlus — Laravel 12 rebuild

A strangler-fig, domain-by-domain rebuild of the legacy eSchoolPlus (Yii2) school
ERP on Laravel 12, per the approved **Modernization Blueprint** and **Master
Implementation Plan** (see [`docs/`](docs/)).

**Stack:** PHP 8.3+ · Laravel 12 · Livewire 3 + Alpine + Tailwind 4 · MySQL 8
(utf8mb4/InnoDB) · Sanctum · Redis + Horizon · Pest · `spatie/laravel-permission`.

## Slice 0 — Foundation Platform & Migration Harness ✅

This branch delivers the shared platform every later slice consumes. The
primitives live in [`app/Support/`](app/Support/README.md); business domains will
live in `app/Domain/`. No business features yet.

See [`app/Support/README.md`](app/Support/README.md) for the subsystem guide
(tenancy, RBAC, audit, sequences, money, notifications, queue, ETL harness).

## Local setup

Requires a MySQL 8 and a Redis instance. With them running (e.g. on `127.0.0.1:3307`
and `127.0.0.1:6380` — see `.env`):

```bash
composer install
cp .env.example .env && php artisan key:generate   # then fill DB/Redis/cron secrets
php artisan migrate --seed                          # schema + seeded super-admin
npm install && npm run build

# ETL demo (builds a representative dirty legacy DB, then profiles it):
php artisan etl:install-legacy-sample
php artisan etl:profile                             # → storage/app/private/etl/*.md
```

### Databases

| Connection | Purpose | Access |
| --- | --- | --- |
| `mysql` (`eschoolplus`) | Target application schema | read/write |
| `legacy` (`eschoolplus_legacy`) | Legacy source for the ETL harness | **read-only** (SELECT-only user) |
| `legacy_seed` | Dev/test fixture installer only | writable (never used at runtime) |

Secrets live only in `.env` (gitignored). `.env.example` documents every key with
placeholders — no credentials are committed.

## Running it

```bash
php artisan test          # full Pest suite incl. the sequence concurrency test
composer run dev          # serve + queue worker + vite + logs
php artisan horizon       # queue dashboard (super-admin only)
```

Sign in at `/login` with the seeded super-admin
(`SUPER_ADMIN_EMAIL` / `SUPER_ADMIN_PASSWORD`, default `superadmin@eschoolplus.test`).

## Scheduler (one authenticated cron — B.1#8)

Add a single OS crontab entry; it drives the framework scheduler:

```cron
* * * * * cd /path/to/eschoolplus && php artisan schedule:run >> /dev/null 2>&1
```

There is no public/unauthenticated cron. For platforms without OS cron,
`POST /system/cron/run` (bearer `SYSTEM_CRON_TOKEN`) runs the scheduler.

## Engineering invariants

This codebase enforces the Master Plan's Part B.1 constitution: no plaintext
credentials, authorize every action (deny-by-default), no secrets in source, FKs +
utf8mb4 + InnoDB, exact money, transaction-safe sequences, everything slow is
queued, no public cron, academic year is a dimension, structured audit on writes,
CSRF on. See the review gates in `docs/eSchoolPlus_Master_Implementation_Plan.md`.
