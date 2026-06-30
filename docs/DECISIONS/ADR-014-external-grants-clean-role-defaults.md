# ADR-014 — External grants: clean role-based defaults over legacy per-user grant replay

**Status:** Accepted (HALT-1 signed off 2026-06-30) · **Slice:** 2 · **Date:** 2026-06-30

> **This ADR is the halt-(1) deliverable, now signed off.** Decision **(b)
> product-clean** was approved at review: **mint** the 253 catalogued action
> permissions as product vocabulary, and **do not** load the 9,159 legacy
> `externaluser_master` per-user grants. The mint was executed as an explicit,
> reviewed, privilege-affecting step; no per-user legacy grant was written.

## Context

The deferred `externaluser_master` load was presented for review in
`docs/eSchoolPlus_Slice2_External_Grant_Review.md` (read-only analysis,
`identity:analyze-external-grants`). The legacy table is a per-user, per-screen,
per-button grant matrix — one row = `(user_id, submenu_id, button_name)` — that
gave **individual** external users (parents/students/e-comm) fine-grained access.

The analysis (live data, 2026-06-26) found:

| Metric | Value |
| --- | --- |
| source grant rows | **9,159** |
| rows resolving to a loaded user | 4,863 |
| rows with no loaded user | 4,296 |
| distinct users with grants | 319 → 232 resolvable, 87 unresolved |
| permissions already catalogued (Slice 1, view-only) | 155 touched |
| **new permissions a load would MINT** | **253** (create×84, update×84, delete×84, fulfill×1) |
| max distinct permissions for one user | 392 |

Loading these grants would require **minting 253 new permissions** (not in the
Slice-1 view-only catalogue, OQ-8) **and** replaying up to 392 per-user overrides
across 232 users — a large, opaque per-user privilege surface, with 87 users
(4,296 rows) not even resolvable to a loaded account.

## Decision

Under **Path B (ADR-009 — product rebuild, legacy data is a reference not a
fidelity target)** we take the **product-clean** option:

1. **Mint the 253 permissions as first-class PRODUCT vocabulary.** They are the
   `create`/`update`/`delete` (+ e-comm `fulfill`) actions the new product needs
   to manage its resources (admissions, comms, invoicing, library, payments,
   reports, …). The legacy grant table only *informed which resources are
   action-managed*; the permissions stand on their own product merit.
   - Frozen list: `database/data/slice2_product_permissions.php`
   - Accessor: `App\Domain\Identity\Access\ProductPermissionCatalogue`
   - Minted by `Database\Seeders\Slice2AccessSeeder` (`findOrCreate`, idempotent).
   - Kept **separate** from `slice1_permission_catalogue.php`, which is
     deliberately view-only (OQ-8); the Slice-1 catalogue test still asserts it
     contains no `create`/`update`/`delete`.

2. **Do NOT load the 9,159 legacy per-user grants as production grants.** External
   users will receive **clean role-based default permissions designed in the
   product**, not a replay of legacy per-user grants. The mint binds the 253
   permissions to **no role and no user** — the role-based defaults are a separate,
   deliberate design step (follow-up), so this ADR expands the *vocabulary* without
   changing *who can do what*.

3. **Keep the legacy external grants in reference/quarantine only.** The committed
   analysis JSON (`storage/app/private/students/external-grants-analysis-*.json`)
   and the review doc are the sufficient reference record. We do **not** create
   users to receive grants, and we do not persist per-user legacy overrides.

This **supersedes recommendation #2** of the external-grant review (which proposed
loading grants for the 232 resolvable users, dry-run + drift proof first).
Recommendation #1 (mint the 253) is **adopted**; recommendation #4 (collapse into
external roles) is the basis of the future clean role-based defaults.

## Why product-clean (not faithful replay)

- **Authorization clarity.** A small set of designed external roles is auditable;
  392 per-user overrides across 232 users is not. Invariant B.1#2 (authorization
  on every action, derived from policy) is better served by roles than per-user
  grant sprawl.
- **No replay of legacy debt.** The legacy per-user matrix encodes years of
  ad-hoc grants; replaying it imports that debt wholesale. Path B explicitly
  relaxes fidelity to legacy data so we don't.
- **Deny-direction (E.2).** 87 unresolved users / 4,296 rows would otherwise need
  either fabricated accounts or silent drops — neither acceptable. Not replaying
  side-steps the whole class.

## Consequences

- Permission vocabulary grows **200 → 453** (`+253`) in the app DB. Verified:
  all 253 present, **0 bound to any role**, `model_has_permissions` (per-user
  direct grants) **= 0**.
- The product owns its external-permission model. Designing the clean external
  role defaults (who gets `*.create/update/delete` by role) is a tracked
  **follow-up** before external self-service ships.
- The legacy grant analysis remains as committed reference; re-running
  `Slice2AccessSeeder` is idempotent (B.8) and grants nothing new.

## Follow-up

- **FU:** design and seed clean role-based default permissions for external roles
  (parent/student/e-comm) over the now-minted product vocabulary — replaces, in
  product terms, what the legacy per-user grants attempted.
