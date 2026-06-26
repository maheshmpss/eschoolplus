# Product Principles

The values that guide *what* we build and *what kind of product it is* — above
the engineering invariants (which say *how we build*). When a trade-off isn't
covered by an invariant, decide in favour of these. The engineering constitution
is in `CLAUDE.md` / Master Plan B.1; this is the product layer.

> **Posture change (2026-06-26, ADR-009).** This document used to lead with
> "faithful migration." It no longer does. eSchoolPlus is a **product relaunch we
> own**, not a faithful migration for a client. Legacy data is a **test corpus and
> feature reference**, not a fidelity target. The principles below reflect that.

## North star

**Build the best school ERP, not a copy of the old one.** We are aiming to be
best-in-class on **speed, load time, UX, usability, and capability** — a product
a school would choose on its merits, not a like-for-like reproduction of a legacy
system. "Matches the old system" is **not an acceptance criterion** and never
appears in a Definition of Done. The legacy app tells us *what problems schools
have* and *what breadth is expected*; it does not tell us *how the new product
should look, feel, or perform*. When the legacy behaviour is slow, confusing, or
wrong, we build the better thing and treat the legacy behaviour as the
counter-example.

## 1. Speed is a measurable feature

Performance is not a "nice to have" we tune later — it is a headline feature with
**numeric targets the Acceptance gate checks** on realistic data volumes (not an
empty dev database). A slice that misses these targets is not done, the same way a
slice with a failing test is not done.

- **Dashboard interactive < 1s** on a warm cache; **< 2.5s cold**.
- **List / table views < 500ms server response at p95** on realistic volumes
  (seeded to production-scale row counts for the slice's domain).
- **No N+1 queries ship.** Query counts are asserted in feature tests for hot
  paths; an N+1 introduced by a change is a blocking finding.
- **Hot query paths are indexed for the real shape before merge** — the
  `(school_id, academic_year_id, …)` composite shape that every tenant-scoped,
  year-scoped read filters on. Index design is reviewed at the Schema gate, not
  retrofitted after a slow-query report.
- **Large datasets are paginated, never fully loaded.** No unbounded
  `->get()`/`->all()` on a domain table in a request path; lists stream or
  paginate.
- **Heavy work is queued** (B.1#7) — exports, PDFs, bulk imports, messaging,
  rollovers — so request latency stays flat regardless of payload size.

## 2. A clean, modern UI

One coherent product, not a patchwork of legacy screens.

- **One design system.** A single set of components, tokens, and patterns; no
  per-screen bespoke styling. Consistency is a feature.
- **Mobile-first and responsive.** Every screen is usable on a phone; layouts
  adapt rather than degrade. Many of our users (parents, field staff) are
  phone-only.
- **Obvious over clever.** The common task is reachable without training; we
  optimise for the cashier, the class teacher, the admissions clerk — not for the
  power user's keyboard shortcuts. Discoverability beats density.
- **Fast feedback.** Every action acknowledges immediately (optimistic UI,
  spinners, inline validation); the user is never left wondering whether a click
  registered.
- **Accessible.** Keyboard-navigable, sufficient contrast, labelled controls,
  semantic markup — WCAG-minded by default, not as a remediation pass.

## 3. Trust through integrity

The engineering invariants are not overhead — they are **why a school can trust us
with twenty years of student and financial records**, and we sell them as such.
Hashed credentials everywhere, authorization on every action, exact money,
gapless transaction-safe financial sequences, DB-enforced referential integrity,
structured audit on every write, year-as-a-dimension, and validated input are the
product's safety story. A competitor that stores plaintext passwords or
reconciles money in floats is not a safe place for a school's data; we are. These
twelve invariants (CLAUDE.md / Master Plan B.1) stay **firm regardless of this
posture change** — relaxing fidelity to legacy data never relaxes correctness.

## 4. Multi-tenant by construction

Single-install and SaaS are the **same code**, differentiated only by
configuration — not a fork, not a "SaaS edition."

- **Every domain table is tenant-scoped** (`school_id` / tenant key), enforced by
  the platform's tenancy primitives, not by hand in each query.
- **Isolation is tested.** Cross-tenant read/write leakage is a security finding;
  we have tests that assert tenant A cannot see or mutate tenant B's data.
- A single-school deployment is just a SaaS instance with one tenant. We never
  build a tenancy shortcut that a multi-tenant deployment would have to undo.

## 5. Self-service

The product onboards and configures itself; we are not a managed-migration
consultancy.

- **Import as an onboarding feature.** The ETL/import harness is a *product
  surface*: a school imports its existing data through a guided flow with
  profiling, a dry-run preview, quarantine of ambiguous rows, and reconciliation
  — not a back-office script an engineer runs. (See Principle 7 on legacy data as
  the test corpus for exactly this feature.)
- **Admins self-configure.** Roles, permissions, academic years, fee structures,
  schools/branches — set up in-product, without code or a support ticket.
- **Self-service reporting.** Parameterised, exportable reports and dashboards the
  school builds and schedules itself (Blueprint Phase 5 P2), not bespoke reports
  we hand-write per customer.

## 6. Capable where it counts

- **Match legacy breadth** of functionality — students, fees, exams, admissions,
  store, communication, and the rest of the seventeen domains. Breadth is the
  reference bar the legacy system sets, and we meet it.
- **Exceed on the Blueprint Phase 5 gaps** — the places a contemporary School ERP
  goes beyond the legacy app: unified RBAC, queryable immutable audit, token API
  + push, self-service reporting, gateway-agnostic payments with refunds, unified
  multi-channel communication (incl. WhatsApp), timetable/LMS depth, compliance
  (DPDP-style consent/retention), and analytics. Breadth gets us to parity;
  closing these gaps is how we win.

## 7. Legacy data is the test corpus, not the target

The legacy database is a **gift of realistic, messy, real-world data** — we use it
to prove the import feature and to learn the domain, **not** as a schema or
fidelity target.

- **Design each domain schema correctly** for the new product; do not contort the
  model around dirty legacy columns. (Concretely: there is no clean legacy student
  key — `txtGRNO` ~99% empty, `numGRNO` ~34% missing and school-scoped,
  `numStudentID` ~15% missing and many-to-many, ~6k junk rows. We design a clean
  student identity and import *into* it; we do not inherit that mess. See
  ADR-009.)
- **Seed with the clean subset + synthetic demo data**, so dev and demo
  environments are realistic *and* coherent.
- **The dirty legacy rows become test cases for the import feature** — every junk
  row, missing key, and many-to-many tangle is a fixture that proves the importer
  profiles, quarantines, and reconciles correctly.
- We still keep **lineage** on imported rows (`legacy_*` keys) so an imported
  value is traceable — but lineage is for the school's confidence in *their*
  import, not a contract that our schema mirrors theirs.

## 8. Built to evolve

The system isn't done when the code works — it's done when the next person can
extend it.

- **Modular monolith.** One deployable, partitioned into domain modules with
  explicit boundaries and cross-module calls through interfaces/events — so a
  domain can later be hardened or extracted without a rewrite (Blueprint Phase 6).
- **ADRs for every non-obvious decision**, immutable and superseding — the
  project's institutional memory, read before re-litigating a settled call.
- **Docs-as-Definition-of-Done.** CHANGELOG, ARCHITECTURE, ADRs, and the GLOSSARY
  are updated as part of every slice, so the product's memory never depends on
  whoever wrote the code.

## How these are enforced

These principles are checkable, not aspirational. The five review gates
(CLAUDE.md / Master Plan A.2) carry them:

- **The Acceptance gate enforces the measurable targets in Principle 1.** A slice
  passes acceptance only when, on **realistically-volumed seed data**:
  - the dashboard is interactive in **< 1s warm / < 2.5s cold**;
  - its list/table endpoints return in **< 500ms server time at p95**;
  - **query-count assertions** on its hot paths show **no N+1**;
  - its tenant-/year-scoped reads are served by a **`(school_id,
    academic_year_id, …)` composite index** (verified at the Schema gate before
    merge);
  - no request path **fully loads** an unbounded result set (pagination/stream);
  - heavy work is **queued**, not synchronous.
  "Matches the old system" is **not** among the acceptance criteria; the numeric
  targets above are.
- **The Security gate enforces Principle 3 and the tenant-isolation half of
  Principle 4** — no plaintext, every action authorized, no cross-tenant leakage
  (isolation tests).
- **The Schema gate enforces the index/shape requirement** of Principle 1 and the
  **tenant-scoping** of Principle 4 (every domain table carries and is scoped by
  its tenant key).
- **The Architecture gate enforces Principle 8** — module boundaries, no
  cross-domain reach-through, integrations behind interfaces.
- **The Code gate** keeps the standards (Pint/Larastan, tests, no dead code) that
  the rest depends on.

A slice that "works" but misses the speed or isolation targets is **not done** —
the same standing as a slice with a failing test.
