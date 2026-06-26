# CLAUDE.md — persistent working agreement for this repo

The standing contract for **every** Claude Code session (and human) working in
eSchoolPlus. Read it first; it governs how work is done here. Detail lives in the
linked docs, but the rules below are binding regardless of the task.

## What this project is

A from-scratch **Laravel 12** modernization of a legacy PHP eSchoolPlus school-ERP
(students, fees, exams, admissions, store, communication). Work ships in
**vertical slices**; each consumes the shared platform (`App\Support`) and
migrates its slice of legacy data with a proven reconciliation. The legacy DB is
the source of truth until each domain is cut over.

- **Vision:** `docs/eSchoolPlus_Modernization_Blueprint.md`
- **Plan, gates, invariants:** `docs/eSchoolPlus_Master_Implementation_Plan.md`
- **How it works now:** `docs/ARCHITECTURE.md`
- **Decisions:** `docs/DECISIONS/` (ADRs) · **History:** `docs/CHANGELOG.md` · **Vocabulary:** `docs/GLOSSARY.md`
- **Product values:** `docs/PRODUCT_PRINCIPLES.md` (what we build & how we treat the school's data)

## Posture: invariants firm, everything else flexible for quality

The 12 invariants below are **non-negotiable** — no slice, refactor, or shortcut
may violate one. *Everything else* (structure, naming within convention, how far
to build, which patterns to use) is **flexible in service of quality**: prefer
the correct, complete, well-tested solution over literal plan-fidelity. When the
real data contradicts the plan, **surface the finding** (ADR + flagged artifact)
and do the right thing — don't silently work around it, and don't bend an
invariant to make a plan step fit.

**Product north star (read `docs/PRODUCT_PRINCIPLES.md`).** This is a **product
relaunch we own**, not a faithful migration for a client — best-in-class on speed,
load time, UX, usability, and capability. "Matches the old system" is **not** an
acceptance criterion. Legacy data is a **test corpus and feature reference, not a
fidelity target** (Path B — ADR-009). The product principles set measurable
Acceptance-gate targets (dashboard <1s, list views <500ms p95, no N+1, indexed
hot paths) and the multi-tenant / self-service / capability bar. The 12 invariants
below stay firm regardless — Path B relaxes fidelity to legacy data, never a
correctness invariant.

## The 12 engineering invariants (the constitution — Master Plan B.1)

Each is derived from a legacy Critical/High finding it eliminates. Every review
gate checks against these.

1. **No plaintext credentials, ever.** All identities (staff/student/parent/
   e-comm) hashed; no second plaintext column. *(kills S-1, S-2)*
2. **Authorization on every action**, server-side, via policy. Menu/UI visibility
   is *derived from* permissions — never the access control itself. *(kills S-7)*
3. **Secrets only in `.env`/secrets store.** Source contains no credentials, keys,
   or gateway passwords. (Quote env values containing `#`.) *(kills S-5, S-9)*
4. **Referential integrity at the database.** FKs on the core graph; orphans
   impossible by construction after migration. *(kills D-1)*
5. **Money is exact.** `DECIMAL` or integer minor units, never float; currency
   arithmetic centralised. *(kills the float-money risk)*
6. **Financial sequences are transaction-safe.** Receipt/voucher numbers
   allocated atomically inside the transaction with a uniqueness constraint — no
   read-increment-write counter rows, no `MAX()+1`. *(kills D-2)*
7. **All slow/external work is queued.** SMS, email, FCM, PDF/Excel, Tally export,
   payment callbacks, year rollover — never synchronous in a request. *(kills P-5)*
8. **No public/unauthenticated cron.** Framework scheduler behind one
   authenticated system cron entry. *(kills S-4)*
9. **Academic year is a dimension, not duplicated data.** Year-scoped facts carry
   `academic_year_id`; master identities are single. *(kills D-3)*
10. **Structured audit on every write.** Who/what/when/old→new on auditable
    models; auth events captured separately and structurally. *(kills U-2)*
11. **utf8mb4 + InnoDB everywhere.** No latin1, no MyISAM in the target.
    *(kills P-3, P-4)*
12. **CSRF on; input validated.** Framework CSRF for web; Form Request validation
    on every write; no raw SQL with interpolated input. *(kills S-3, S-8)*

Two corollaries that apply to all migration work:
- **Legacy is read-only.** ETL reads the `legacy` connection (SELECT-only);
  migrated data is written **only** through idempotent upserts. Re-running any
  loader must be safe (B.8).
- **Ambiguity halts — quarantine, never guess.** Deny-direction: never
  auto-escalate privilege; flag unclear mappings for human review (E.2).

## Coding standards

- **Style:** `declare(strict_types=1)`, `final` where applicable, constructor
  property promotion, docblocks that name the invariant/ADR a class upholds.
  Pint formats; **CI fails on new violations**. No suppression without an inline
  justification.
- **Static analysis:** Larastan **level 5** (raising over time). Fix the cause —
  no `@phpstan-ignore`, baseline entries, or silencing casts.
- **Namespaces:** platform primitives → `App\Support\<Domain>`; business slices →
  `App\Domain\<Domain>`. Don't put business logic in `Support`; don't
  re-implement a `Support` primitive in a domain (Architecture-gate fail).
- **Naming (B.3):** `snake_case` plural tables, singular models, surrogate `id`
  PKs, `<entity>_id` FKs. **No Hungarian prefixes** (`txt`/`num`/`dt`/`bl`) — the
  legacy lineage is mapped in `GLOSSARY.md`. Status = enum/lookup, never free
  string. Conventional commits.
- **Size budgets (B.4):** controllers thin (no business logic); fat logic in
  Actions/Services; integrations behind an adapter interface (no provider SDK in
  a domain service). The 3,890-line legacy controller is the anti-pattern.
- **Testing (B.7):** unit/feature tests for every service, action, policy;
  **authorization tests** (allow intended role, deny others); **reconciliation
  tests** for migrated data (counts/totals/checksums vs legacy); **concurrency
  tests** for sequence issuance and callback idempotency. Tests run on real
  MySQL 8 (not SQLite).

## The five review gates (each blocking — Master Plan A.2)

Every PR passes all five; any unchecked **must** item blocks merge.

1. **Architecture** — module boundaries respected; no cross-domain reach-through;
   correct namespace; integrations behind interfaces; no god classes.
2. **Code** — standards pass (Pint/Larastan, zero new violations); no dead code,
   commented-out blocks, `dd()`/`var_dump`, or **dated backup files** (hard fail);
   meaningful tests; no `TODO` hiding an unmet criterion.
3. **Schema** — FKs on real relationships with explicit on-delete; correct types
   (DATE/DATETIME, DECIMAL/minor-units, enums); utf8mb4 + InnoDB; hot-shape
   composite indexes; reversible migrations; idempotent seeders.
4. **Security** — no plaintext; every action authorized server-side; no secrets in
   source; CSRF + Sanctum (expiry/rate-limit/lockout); parameter binding only; no
   debug tooling in non-local; Form Request validation on every write.
5. **Acceptance** — feature parity for the slice; **data reconciliation passes**
   (rejects quarantined and explained); UAT sign-off; performance sanity;
   documented rollback/flag.

## Halt-point rules (stop and get human review)

Some steps are not the agent's to take unilaterally. **Stop, present the
evidence, and wait for explicit go-ahead** before:

1. **Privilege-affecting wiring** — before minting/binding permissions, roles, or
   policies that change who-can-do-what. Present the reviewed catalogue + the
   derivation rules and resolve ambiguous mappings *first* (no guessing).
2. **Any irreversible or real-data load** — before writing real
   credentials/grants/identities, running a destructive migration, or anything
   hard to undo. **Dry-run + reconciliation diff first**, reviewed, *then* load.

Both halts were exercised in Slice 1 (catalogue review before wiring; dry-run
drift proof before the live grant load). Honor them on every comparable step.
Also confirm before outward-facing or hard-to-reverse actions generally; approval
in one context doesn't carry to the next.

## Definition of Done (a slice is done only when all six hold)

1. **All five gates green**; PR merged to `develop`; slice tagged.
2. **Tests green in CI**, covering the slice's services/policies/critical paths;
   migrations reversible; seeders idempotent.
3. **Data reconciliation passes** where data is migrated — counts/totals/checksums
   vs legacy, rejects quarantined and **explained** (never silently dropped).
4. **Security holds** — no plaintext, every action authorized, no secrets in source.
5. **Field-mapping dictionary** marked "migrated + reconciled" for loaded tables;
   deferred items moved to the backlog **with a reason**.
6. **Living docs current** *(hard checklist item — a slice is not done until its
   docs are)*:
   - a `docs/CHANGELOG.md` entry (what · why · invariant/finding · test delta);
   - `docs/ARCHITECTURE.md` updated if primitives/modules/boundaries changed;
   - an **ADR** in `docs/DECISIONS/` for every non-obvious decision;
   - `docs/GLOSSARY.md` extended for any new legacy→new term lineage.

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

## How to work here

- Commit only when asked; branch off `main`/`develop` — never commit to the
  default branch directly. Conventional commits; end messages with the
  Co-Authored-By trailer.
- Build wide and correct over literal plan-fidelity; raise new findings as ADRs +
  flagged artifacts, not silent workarounds.
- Keep the legacy connection read-only; all migrated writes are idempotent
  upserts. When in doubt at a halt point, stop and ask.
