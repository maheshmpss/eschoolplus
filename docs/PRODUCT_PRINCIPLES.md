# Product Principles

The values that guide *what* we build and *how we treat the school's data* —
above the engineering invariants (which say *how we build*). When a trade-off
isn't covered by an invariant, decide in favour of these. The engineering
constitution is in `CLAUDE.md` / Master Plan B.1; this is the product layer.

## 1. Faithful migration over clever migration

The legacy system is the source of truth until each domain is cut over. Migrate
data so that **what a user could do and see before, they still can** — no
privilege drift, no silent loss. A migration that "improves" by quietly dropping
or re-interpreting data is a defect, not an upgrade. Prove parity with tests and
reconciliation before adding anything new.

## 2. Security is not a feature — it's a precondition

No plaintext credentials, ever. Authorize every action server-side. No secrets in
source. These are non-negotiable even when they slow a slice down. The legacy
Criticals (plaintext passwords, menu-as-authorization, secrets in code) are the
reason this project exists; re-introducing one fails the slice.

## 3. Least privilege, deny-direction

When deriving access, **default to less, never more**. Never auto-grant a higher
tier (no automatic Super Admin). Narrowing someone's scope pending confirmation is
safe; over-granting is a breach. Corrections only ever *add* privilege after a
human confirms — never the reverse by accident.

## 4. Ambiguity halts — a human decides

Real legacy data is messy and contradicts the plan. When a mapping is unclear,
**quarantine and flag it for a person** — never guess. Build the machinery, run a
dry run, present the diff, and stop for sign-off before any irreversible or
privilege-affecting step. The school owns the ambiguous calls; defaults stand
only until they answer.

## 5. Everything is traceable

Every migrated row keeps its legacy lineage (`legacy_*` keys) so any value can be
traced back to its origin. Every decision is an ADR; every change is a CHANGELOG
entry; every write is audited. If someone asks "why is this user a School Admin?"
the answer is reconstructable from the data and the docs, not from memory.

## 6. The school is in the loop

Flagged and quarantined records are presented as **clean, plain-language
artifacts the school can confirm** (not buried in logs). Migration is a
collaboration: we surface what we couldn't decide automatically and let the
domain experts (cashier, exam coordinator, admin) decide.

## 7. Ship vertical slices, not horizontal layers

Each slice is a thin, shippable, end-to-end increment with its own acceptance and
reconciliation. We don't build a half-finished platform across everything; we
finish one domain to a provable standard, then move on. Deferred work moves to the
backlog **with a reason**, never silently dropped.

## 8. Quality over plan-fidelity (within the invariants)

The plan is a guide, not a cage. When the data or the right design diverges from
the plan, do the correct, complete, well-tested thing and record why. The only
hard constraints are the engineering invariants — everything else bends toward
quality.

## 9. Idempotent and reversible by default

Loads re-run safely; migrations reverse (or have a tested forward-fix). A migration
you can't re-run or undo is a liability — the legacy "dated backup table" habit is
the anti-pattern we are deleting. Version control is the history.

## 10. Documentation is part of the product

The system isn't done when the code works — it's done when the next person can
understand it. CHANGELOG, ARCHITECTURE, ADRs, and the GLOSSARY are updated as part
of every Definition of Done, so the project's memory never depends on whoever
happened to write the code.
