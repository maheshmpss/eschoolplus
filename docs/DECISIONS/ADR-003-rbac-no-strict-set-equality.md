# ADR-003 — RBAC migration proves no-loss + no-escalation, not strict set equality

**Status:** Accepted · **Slice:** 1 · **Date:** 2026-06-25

## Context

The Slice 1 acceptance criterion was phrased as: "the union of grants derived
from all legacy permission schemes **==** the new role/permission set." Taken
literally, `==` (strict set equality) is impossible under role-based access
control: a role groups capabilities, so a role's permission set is necessarily
**broader** than any single user's exact historical grants. Demanding strict
equality would either force a unique role per user (defeating RBAC) or fail every
real migration.

The legacy data made this concrete: of 252 users, only `user 4` carried an
explicit `user_master` grant; everyone else's authority came from role
derivation, not stored grants. There is nothing to set-equate against for 251
users.

## Decision

Interpret the acceptance criterion as the two invariants it actually intends:

1. **No silent loss** — every permission a user held in legacy is present in
   their derived role (`legacy ⊆ derived role`).
2. **No escalation** — no user gains a higher privilege tier than legacy
   intended; specifically **zero** users are auto-promoted to Super Admin.

Anything not represented (orphaned grants, deferred schemes, quarantined users)
is **enumerated explicitly**, never silently dropped.

## Consequences

- The privilege-drift proof asserts `loss == 0`, `super_admins == 0`, `dangling
  permissions == 0`, and `bucketed users == total` — not raw set equality.
- Proven by test against real legacy data (`PrivilegeDriftReconciliationTest`)
  and post-load (`PostLoadVerifier`: 252/252 assignments match the dry-run).
- Reviewers must read "==" in any future acceptance text as this no-loss +
  no-escalation pair. Superseding it requires a new ADR.
