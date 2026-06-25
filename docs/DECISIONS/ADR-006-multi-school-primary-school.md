# ADR-006 — Multi-school users get a primary school; full membership deferred

**Status:** Accepted · **Slice:** 1 · **Date:** 2026-06-25

## Context

The field-mapping dictionary assumed `users.numSchoolCode` is a single school
code. The real data revealed **67 users whose `numSchoolCode` is a CSV** (e.g.
`1,2,3,5,6`) — admins and staff who operate across multiple campuses. The new
unified `users` table has a single `school_id` (the tenant key consumed by
`TenantScope`). A single FK cannot represent multi-campus membership.

## Decision

Assign each multi-school user the **primary (first listed, resolvable) school**
as `school_id` — a **least-privilege default** that narrows their tenant
visibility rather than widening it. Do **not** assign `NULL` (which means
"spans all tenants" = super-admin scope, an escalation). Flag all 67 in the
review artifact with their full legacy CSV for the school to confirm. The raw
CSV remains re-readable in the read-only legacy DB, so no information is lost.

A many-to-many `user ↔ school` membership pivot is **deferred** until a slice
actually needs multi-school scoping; it is not built speculatively.

## Consequences

- No multi-school user is silently over-granted (would see all schools) or
  under-served beyond a single, predictable primary.
- Role **permissions** are unaffected — only cross-school *visibility* is
  narrowed pending confirmation.
- When multi-school scoping is needed, the pivot is added and re-populated from
  legacy idempotently; `TenantScope` gains a membership check at that point.
