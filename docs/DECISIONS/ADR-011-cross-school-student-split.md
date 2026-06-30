# ADR-011 — Cross-school students: split into separate identities, never auto-merge

**Status:** Accepted · **Slice:** 2 · **Date:** 2026-06-26

## Context

Profiling the live legacy `student_master` found **3,642 distinct `numStudentID`
values that appear under more than one `numSchoolCode`**. There are two readings:

- a genuinely transferred student the school wants tracked as one person across
  campuses; or
- ID reuse / data entry across campuses (supported by the finding that **81
  `numStudentID`s map to more than one distinct student name** — the ID is not a
  reliable person identifier).

A faithful merge would unify these into one identity across schools. But the
identity model (ADR-010) is keyed `(school_id, gr_number)`, and GR numbers are
**school-scoped** — the same GR in two schools is two different registrations.

## Decision

**Default to a separate `students` identity per school.** A legacy student
appearing under schools 2 and 3 becomes **two** `students` rows (one per school),
each carrying its own enrolments. We do **not** merge identities across schools
on dirty legacy data.

This is a **deny-direction** call (E.2 "ambiguity halts — never guess"): a wrong
**split** is cheap to fix later (add a cross-school person link, merge two records
the school confirms are the same child). A wrong **merge** is destructive and
hard to unwind (one student's records, fees, and audit trail entangled with
another's; un-merging risks mis-attributing financial and academic history).

When the *only* available identity signal for a row is a `numStudentID` that
spans schools **and** the row lacks a clean school-scoped GR, the row is too
ambiguous to place — it is **quarantined** with reason `cross_school_ambiguous`
(ADR-013) rather than assigned to a guessed school.

A future "same person across schools" link (a `person` supertype or a
cross-school student link table) is **deferred** until a slice needs it, and will
be populated from school-confirmed matches — not inferred from dirty IDs. This
mirrors the Slice 1 multi-school decision (ADR-006).

## Consequences

- No student's records are silently entangled with another's across tenants;
  tenant isolation (PRODUCT_PRINCIPLES §4) holds by construction.
- Clean cross-school rows (with a school-scoped GR) import cleanly into per-school
  identities — no special handling, no quarantine.
- Truly ambiguous GR-less cross-school rows are surfaced for human review, not
  fabricated.
- If the school later confirms two per-school records are one child, a deliberate
  merge/link is a reversible, reviewed operation — the safe direction.
