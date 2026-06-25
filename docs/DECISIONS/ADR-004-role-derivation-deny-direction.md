# ADR-004 — Role derivation is deny-direction: quarantine, never guess

**Status:** Accepted · **Slice:** 1 · **Date:** 2026-06-25

## Context

Legacy has **no roles table**. A user's real role must be derived from four
weak signals (`user_type`, `master_admin`, `location_admin`, `staff_designation`)
plus a near-dead `role_id` (251/252 NULL; the one value, 8, has nothing to
resolve against). The real distribution broke the originally-planned rule:

- **No `location_admin`-only users exist** — every admin flag co-occurs with
  `master_admin`, so "location_admin → School Admin" derived zero users.
- `master_admin = 1` is 13% of users — mapping all to Super Admin would mint 33
  cross-tenant super-admins (an escalation risk).
- Designations like `JUNIOR CLERK` or blank/NULL don't map to a clean role.

## Decision

Derive roles **deny-direction** (confirmed with the school, §4a of the
permission catalogue):

- **Never auto-assign Super Admin.** Any admin flag → School Admin (school-scoped);
  true Super Admins are a manual, named shortlist (default: none).
- The e-commerce domain signal beats the admin flag (`user_type=ecomm` → Store
  Manager even if `master_admin=1`).
- Clean designations map (`TEACHER`→Teacher, `CO-ORDINATOR`→Academic Coordinator).
- **Ambiguous cases quarantine, not guess** (E.2 "ambiguity halts"): unmapped
  clerical titles → constrained `Staff` (flagged); blank designation → `Staff`
  with no permissions; no-signal users → no role. All are listed for the school
  to confirm; **defaults stand until they answer**.
- Legacy `role_id` is retained as a trace column but **never** selects a role.

## Consequences

- Zero privilege escalation by construction (proven: 0 auto Super Admins).
- 27 users land in flagged/quarantined buckets, enumerated in
  `eSchoolPlus_Slice1_Quarantine_Review.md` rather than silently mis-assigned.
- Re-classifying a quarantined user is a data change + idempotent re-load, not a
  code change. The deny-direction bias means corrections only ever *add*
  privilege after human confirmation — never the reverse by accident.
