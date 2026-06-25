# CLAUDE.md — working agreement for this repo

Governance for any AI/code agent (and humans) working in eSchoolPlus. Read this
first. It is intentionally short; the detail lives in the linked docs.

## What this project is

A from-scratch **Laravel 12** modernization of a legacy PHP eSchoolPlus school-ERP
(students, fees, exams, admissions, store, communication). Work ships in
**vertical slices**; each consumes the shared platform and migrates its slice of
legacy data with a proven reconciliation. The legacy DB is the source of truth
until each domain is cut over.

- **Vision:** `docs/eSchoolPlus_Modernization_Blueprint.md`
- **Plan & gates:** `docs/eSchoolPlus_Master_Implementation_Plan.md`
- **How it works now:** `docs/ARCHITECTURE.md`
- **Decisions:** `docs/DECISIONS/` (ADRs) · **History:** `docs/CHANGELOG.md` · **Vocabulary:** `docs/GLOSSARY.md`

## Golden rules (firm invariants — do not violate)

1. **No plaintext credentials.** Hash everything (bcrypt/argon2id); never migrate
   a `password_text`-style column. Carry existing bcrypt hashes verbatim.
2. **Authorize every action server-side** via a policy, deny-by-default. UI/menu
   is *derived from* permissions — never the reverse (kills legacy S-7).
3. **No secrets in source.** Only `.env` (gitignored); `.env.example` documents
   keys. Quote env values containing `#` (dotenv treats `#` as a comment).
4. **Schema integrity:** FKs for every real relationship; `DATE`/`DATETIME` (no
   varchar dates); money as `DECIMAL`/integer-minor-units (never float); utf8mb4 +
   InnoDB; explicit on-delete.
5. **Legacy is read-only.** ETL reads the `legacy` connection (SELECT-only);
   migrated data is written **only** through idempotent upserts (`AbstractLoader`
   / `updateOrInsert`). Re-running any loader must be safe (B.8).
6. **Ambiguity halts.** When a mapping is unclear, **quarantine and flag for human
   review — never guess.** Deny-direction: never auto-escalate privilege.
7. **No dated backup files / commented-out code / `dd()` / `var_dump`.** Version
   control is the history. This is the #1 legacy anti-pattern we are killing.
8. **Gapless numbers** (receipts/GR/invoices) come from `SequenceService`, never
   `MAX()+1`. **All slow work is queued.** No public cron.

## Conventions

- `declare(strict_types=1)`, `final` where applicable, constructor property
  promotion, meaningful docblocks (reference the invariant/ADR a class upholds).
- Namespaces: platform primitives → `App\Support\<Domain>`; business slices →
  `App\Domain\<Domain>`. Don't put business logic in `Support`, and don't
  re-implement a `Support` primitive in a domain (Architecture-gate fail).
- Naming: snake_case columns, no Hungarian notation (the legacy `txt`/`num`
  prefixes are mapped away — see `GLOSSARY.md`). Conventional commits.
- Keep controllers thin; logic lives in Actions/Services. Integrations behind an
  adapter interface.

## Commands

```bash
composer ci          # pint --test + phpstan (L5) + pest  — the full gate
composer test        # config:clear + pest
composer stan        # larastan level 5
composer lint        # pint (fix)

php artisan migrate --seed
php artisan identity:reconcile-grants   # Slice 1 dry-run drift proof (read-only)
php artisan identity:load-slice1        # idempotent identity/org load
php artisan identity:verify-load        # post-load: assignments match the dry-run
```

Tests run on **real MySQL 8** (not SQLite) — concurrency + migration proofs need
genuine row locks and read the legacy DB read-only.

## Definition of Done (a slice is done only when all six hold)

1. **All five gates green** (Architecture · Code · Schema · Security · Acceptance,
   Master Plan A.2); PR merged to `develop`; slice tagged.
2. **Tests green in CI**, covering the slice's services, policies, and critical
   paths; migrations reversible; seeders idempotent.
3. **Data reconciliation passes** where the slice migrates data — counts/totals/
   checksums vs legacy, with rejects quarantined and **explained** (not dropped).
4. **Security holds:** no plaintext, every action authorized, no secrets in source.
5. **Field-mapping dictionary** marked "migrated + reconciled" for loaded tables;
   deferred items moved to the backlog **with a reason**.
6. **Living docs current** — this is a hard checklist item:
   - a `CHANGELOG.md` entry for the slice/commit-group (what/why/invariant/test delta);
   - `ARCHITECTURE.md` updated if primitives, modules, or boundaries changed;
   - an **ADR** in `DECISIONS/` for every non-obvious decision made;
   - `GLOSSARY.md` extended for any new legacy→new term lineage.

   A slice is **not done** until its docs are current.

## How to work here

- Respect **HALTs**: stop for human review before irreversible or ambiguous steps
  (e.g. before a real grant/credential load — dry-run + reconciliation first).
- Prefer to **build wide and correct** over matching the plan literally; surface
  new findings (e.g. multi-school users, non-unique emails) as ADRs + flagged
  artifacts rather than silently working around them.
- Commit only when asked; branch off `main`/`develop`, never commit to the
  default branch directly. End commit messages with the Co-Authored-By trailer.
