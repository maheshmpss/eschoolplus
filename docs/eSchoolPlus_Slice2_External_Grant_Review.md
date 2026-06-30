# eSchoolPlus — Slice 2 External-Grant Load Review (halt-point 1)

**Slice:** 2 — Student Information (deferred Slice-1 load)
**Status:** 🟡 **Proposal for review — NO grants or permissions have been written**
**Command:** `php artisan identity:analyze-external-grants` (read-only)
**Source:** `legacy.externaluser_master` · **Date:** 2026-06-26

> **Why this halt exists.** Loading `externaluser_master` requires **minting new
> permissions** that are not in the reviewed Slice-1 catalogue. Minting/binding
> permissions is **halt-point 1** (privilege-affecting wiring) — present the
> catalogue + derivation and resolve ambiguity *first*, never guess. This is that
> presentation. The analyzer and (gated) loader are built; nothing is written.

## What the data is

`externaluser_master` is the legacy per-user, per-screen, per-button grant table:
one row = `(user_id, submenu_id, button_name)` where `button_name` is a CSV of
action labels (`View,Create,Update,Delete,Export,…`). It is how the legacy app
gave **individual** external users fine-grained screen/button access.

## Read-only analysis (live data)

| Metric | Value |
| --- | --- |
| source rows | **9,159** |
| rows resolving to a loaded user | 4,863 |
| rows with no loaded user (quarantine candidates) | 4,296 |
| distinct users with grants | 319 → **232 resolvable**, **87 unresolved** |
| permissions already in the catalogue (loadable now) | 155 |
| **new permissions a load would MINT** | **253** |
| max distinct permissions for one user | 392 |

### The 253 permissions to mint (the review subject)

The legacy buttons map (via `LegacyGrantMapper::ACTION_SLUGS`) to action slugs.
The Slice-1 catalogue deliberately minted only `*.view` + explicit button actions
(OQ-8 — no speculative CRUD). Loading external grants would add, across the 84
catalogued resources:

| action | new permissions |
| --- | --- |
| `create` | 84 |
| `update` | 84 |
| `delete` | 84 |
| `fulfill` | 1 |
| **total** | **253** |

The full list is in `storage/app/students/external-grants-analysis-*.json`.

## Why this is a halt, not an auto-load

1. **It triples the write surface of the permission vocabulary** (155 → 408).
   Minting `create`/`update`/`delete` on every resource is a real authorization
   expansion that must be deliberate, not a migration side-effect.
2. **87 users (4,296 rows) don't resolve** to a loaded user — these are external
   accounts not in the Slice-1 user load. Deny-direction: they quarantine; we do
   not create users to receive grants.
3. **Per-user overrides vs roles.** Legacy external grants are per-user. Granting
   253 new permissions directly to 232 users (up to 392 each) is a large per-user
   override surface. We should decide whether these collapse into a small number
   of **external roles** (recommended) or remain per-user grants.

## Recommendation

1. **Mint the 253 permissions** into the reviewed catalogue
   (`database/data/slice1_permission_catalogue.php`) as an explicit, reviewed
   addition — so `catalogueIntegrity()` stays clean (no dangling grants).
2. **Load grants for the 232 resolvable users only**, dry-run-first, with the
   existing **privilege-drift proof** extended to full population (no escalation
   beyond the user's legacy buttons; no loss of a legacy button) — via
   `identity:reconcile-grants` / `identity:verify-load`.
3. **Quarantine the 87 unresolved users** with reasons (no silent drop).
4. Consider collapsing common button-sets into **external roles** before load to
   shrink the per-user override surface (can follow as a refinement).

## Decision required

Approve **minting the 253 permissions** and loading external grants for the 232
resolvable users (dry-run + drift proof first), or defer the external-grant load
to a later slice? Until approved, the analyzer is read-only and **no permission
or grant is written**.
