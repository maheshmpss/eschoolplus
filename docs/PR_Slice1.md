# PR: Slice 1 — Identity, Access & Organisation

**Branch:** `feature/slice-1-identity-access-org` → `develop`
**Scope:** unified identity, RBAC, and org structure; migrate the legacy users + the three permission schemes into one model with **proven no privilege drift**. Consumes Slice 0 primitives (tenancy, RBAC, audit, ETL harness).

## What's included

| Area | Highlights |
| --- | --- |
| FU-1 fixture isolation | ETL fixture installer routed to a throwaway `*_fixture` schema with a hard name-guard; real legacy dump can never be DROPped |
| Permission catalogue | Reviewed `docs/…Permission_Catalogue.md` + generated `slice1_permission_catalogue.php`: 119 legacy screens → **193 permissions** (`<area>.<resource>.<action>`, `*.view` + explicit button actions, no speculative CRUD) |
| Roles | spatie roles extended with **Staff** (constrained landing) + **External User** (Slice 2 grants); idempotent `Slice1AccessSeeder` layered additively on the platform baseline |
| Role derivation (§4a) | `RoleDerivation` implements the stakeholder-confirmed OQ-1…OQ-7 rules, **deny-direction** (no automatic Super Admin); `users.legacy_role_id` retained as trace |
| Identity + org load | `identity:load-slice1` — idempotent upsert of boards (de-dup), designations, schools (per-year collapse 34→7), 252 users (bcrypt carried, `password_text` dropped, primary-school for multi-school users), `staff_profiles` split, derived-role assignment |
| Reconciliation | `identity:reconcile-grants` (dry-run) + `identity:verify-load` (post-load): **252/252 assignments match the dry-run, 0 escalation, 0 silent loss, 0 dangling permissions** |
| API auth (B.5) | `/api/v1/auth/*` on Sanctum — **per-device tokens with expiry, refresh-rotation, logout**; per-`(username,ip)` **lockout** (429 + `Lockout` event) behind a coarse per-IP throttle; username login with a **uniform 401** (no enumeration); **structured auth events** (login/logout/failed/lockout → `auth_events`) |
| Deferred (Slice 2) | `externaluser_master` (9,159) + unresolved `user_authorisations` mapping built & reconciled, load gated; student-credential hasher built & tested, load gated until `students` exists |

## Definition of Done (Slice 1) — status

- ✅ Every legacy user maps to a role (or explicit no-role) — **252/252 reconciled, proven by `Slice1IdentityLoadTest` + `PrivilegeDriftReconciliationTest`**
- ✅ No privilege drift — no escalation (0 auto Super Admins), no silent loss (legacy grants ⊆ derived role), quarantined/deferred **enumerated, never dropped**
- ✅ Hashed credentials for all identity types — bcrypt carried verbatim; `password_text` never migrated; student-credential hasher forces first-login reset
- ✅ School/year scoping enforced — users carry `school_id` (Slice 0 `TenantScope`)
- ✅ Staff log in via API — credentials loaded; **Sanctum per-device tokens, expiry/refresh, rate-limit, lockout, and structured auth events** delivered and tested (`AuthTokenTest`, ADR-008)
- ◐ Open items for school sign-off — `eSchoolPlus_Slice1_Quarantine_Review.md` (defaults stand until answered)

## Key migration findings (validated against real data)

- **`role_id` is dead** — 251/252 NULL; the one value (8) has no roles table → quarantined for trace, user derived by flags.
- **No `location_admin`-only users** — every admin flag co-occurs with `master_admin`; School/Super split is by combination (OQ-2), **no auto Super Admin**.
- **`user_type` is `staff|internal|ecomm|null`** (no `external`) — external grants are a separate population, deferred.
- **Grant schemes are mostly orphaned** — only `user 4` has a live `user_master` grant; the 252 users' authority comes from role derivation.
- **Multi-school users (67)** — legacy `numSchoolCode` is a CSV; assigned the primary school (least-privilege), flagged for membership confirmation.
- **Email is not unique** (100+ shared placeholders) — `username` is the real credential; duplicate emails migrate as NULL.

## How to verify

```bash
php artisan migrate --seed
php artisan identity:reconcile-grants     # dry-run proof (read-only)
php artisan identity:load-slice1          # idempotent load
php artisan identity:verify-load          # post-load: 252/252 match, zero drift
composer ci                               # pint --test + phpstan L5 + pest (97 tests)
```

## Tests

**97 passed (505 assertions).** New in Slice 1: role-derivation rules, permission-catalogue integrity + idempotent seeding, the privilege-drift proof (legacy, read-only), the credential hasher, the end-to-end identity-load integration (252 users, zero drift, idempotent), and the **API-auth suite** (token issue/expiry/refresh/logout, lockout, structured auth events). Pint + Larastan L5 clean.

## Invariants honoured

No plaintext credentials (`password_text` dropped; student creds hashed + force-reset) · authorize every action (deny-by-default; menu derived from permissions, never the reverse) · **no privilege escalation / no silent loss, proven by test** · idempotent, re-runnable loaders (B.8) · read-only legacy access · ambiguity halts (quarantine, not guess) · FKs + utf8mb4 + InnoDB.

## Notes for reviewers

- Two HALTs were honoured: (a) catalogue + role-derivation reviewed before wiring; (b) dry-run reconciliation diff reviewed before the live grant load.
- `academic_years` full load is intentionally deferred (not needed for identity; avoids a single-`is_current` conflict with the seeded current year).
- The legacy connection is SELECT-only; all writes are idempotent upserts into the app DB.
