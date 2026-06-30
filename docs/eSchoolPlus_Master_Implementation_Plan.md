# eSchoolPlus ERP — Master Implementation Plan

**Companion to:** _eSchoolPlus ERP — Modernization & Migration Blueprint_ (approved)
**Prepared for:** Parasight Solutions
**Target platform:** Laravel 12+ / Livewire 3 / Alpine.js / Tailwind CSS / MySQL 8 (or PostgreSQL 16)
**Document type:** Execution plan & governance (planning — defines tasks, standards, and gates; contains no application code or migrations)
**Status:** Draft for review and approval

> **What this document is.** The blueprint answered _what_ and _why_. This plan answers _how the build runs_: the operating model, the non-negotiable engineering invariants, the five review gates, the Slice 0 platform spec, a slice-by-slice work breakdown with acceptance criteria, and the Claude Code working agreement. Code and migrations are produced by Claude Code **per slice, inside the gates** — not here.

---

## 0. How to read this plan

- **Part A — Operating Model & Governance:** the slice lifecycle, the five review gates, Definition of Ready / Done, Git strategy, open-question gating.
- **Part B — Engineering Invariants & Standards:** the "constitution" every gate enforces; conventions for code, schema, API, tests.
- **Part C — Slice 0 Platform Spec:** the shared primitives (RBAC, Audit, Sequences, Money, Notifications, Queue, Tenancy, ETL harness) every later slice consumes.
- **Part D — Slice-by-Slice Master Plan:** Slices 0–7, each with objectives, work items, target-schema intent, data-migration scope, business rules to preserve, acceptance criteria, review focus, and the open questions it depends on.
- **Part E — Claude Code Working Agreement:** the reusable slice-kickoff prompt, guardrails, and PR expectations.
- **Part F — Tracking Artifacts:** open-questions register, slice status board, field-mapping dictionary process.

---

# PART A — Operating Model & Governance

## A.1 The slice lifecycle (one loop per slice)

```
1. SLICE KICKOFF      → confirm Definition of Ready (deps merged, open questions resolved, mapping dict ready)
2. GENERATE           → Claude Code produces the slice (code, migrations, tests, docs) on a feature branch
3. COMMIT             → you commit/push; open a PR per the branching strategy
4. REVIEW GATES       → 5 reviews run against the PR: Architecture · Code · Schema · Security · Acceptance
5. REMEDIATE          → Claude Code addresses gate findings; re-review the deltas
6. MERGE & TAG        → on all-green, merge to develop, tag the slice, update the status board
7. PROCEED            → next slice only after merge + tag of the current one
```

**Rule:** a slice does not start until the prior slice is merged and tagged, **except** the explicitly parallelisable ones (Slice 7 and parts of Slice 6) once Slice 2 is verified.

## A.2 The five review gates (each is blocking)

Every PR must pass all five. A gate fails closed: any unchecked **must** item blocks merge.

### Gate 1 — Architecture Review

- [ ] Module boundaries respected; no cross-domain model reach-through (cross-module access goes via service interface or domain event).
- [ ] No god classes — controllers/services within size budget (see B.4); fat logic lives in Actions/Services, not controllers.
- [ ] New code lives in the correct `Domain/<X>/` namespace; `Shared`/`Support` used only for genuinely cross-cutting concerns.
- [ ] Integrations sit behind an adapter interface; no provider SDK referenced directly from a domain service.
- [ ] No new coupling that would block a later service extraction of OnlineExam / Notifications.

### Gate 2 — Code Review

- [ ] Coding standards pass (Pint/PHP-CS-Fixer, PHPStan/Larastan level agreed in B.6) with zero new violations.
- [ ] No dead code, commented-out blocks, `dd()`/`var_dump`, or **dated backup files** of any kind (hard fail — this is the legacy anti-pattern we are eliminating).
- [ ] Naming follows conventions (B.3); no Hungarian notation in new code/schema.
- [ ] Tests present and meaningful for the slice's services, policies, and critical paths (B.7).
- [ ] No `TODO` that hides an unmet acceptance criterion.

### Gate 3 — Schema Review

- [ ] Every relationship that should be enforced **has a foreign key** (closes legacy D-1); on-delete behaviour is explicit and justified.
- [ ] Correct types: `DATE`/`DATETIME` for dates (no varchar dates), `DECIMAL`/integer-minor-units for money (never float), enums/lookup tables for status.
- [ ] `utf8mb4` charset/collation; InnoDB engine; no MyISAM.
- [ ] Composite indexes exist for the hot filter shape `(school_id, academic_year_id, …)` and for each report query the slice introduces.
- [ ] No god tables re-introduced; one-to-one extension tables only where justified.
- [ ] Migration is reversible (or has a documented, tested forward-fix); seeders are idempotent.

### Gate 4 — Security Review

- [ ] **No plaintext credentials** anywhere; all identities hashed (argon2id/bcrypt). No `password_text`-style column.
- [ ] **Every action is authorized** server-side via a policy (closes legacy S-7); no reliance on menu visibility for access control.
- [ ] **No secrets in source** — all credentials from `.env`/secrets store; config diff confirms none leaked (closes S-5).
- [ ] CSRF on for web; Sanctum tokens for API with expiry + rate-limit + lockout; HTTPS-only cookies (closes S-1/S-3).
- [ ] No raw SQL string concatenation with user input; parameter binding or query builder only (closes S-8).
- [ ] No debug/Gii-equivalent tooling reachable in non-local env (closes S-6); error responses don't leak stack traces.
- [ ] Input validation via Form Requests/rules on every write path.

### Gate 5 — Acceptance Review

- [ ] Feature parity with legacy for the slice's scope, demonstrated against listed acceptance criteria.
- [ ] **Data reconciliation passes** where the slice migrates data (row counts + domain totals + checksums vs legacy; rejects quarantined and explained).
- [ ] UAT sign-off from the relevant school-side power user (cashier for Fees, exam coordinator for Exams, etc.).
- [ ] Performance sanity: hot pages/queries within agreed budget; the slice's large tables are indexed/partitioned as planned.
- [ ] Rollback path for the slice is documented and the feature flag works.

## A.3 Definition of Ready (a slice may start only when…)

- All upstream slices it depends on are merged and tagged.
- Every **open question** it depends on (Part F register) is answered and recorded.
- The **field-mapping dictionary** for the tables it migrates is complete and reviewed.
- Acceptance criteria and the UAT reviewer are named.

## A.4 Definition of Done (a slice is done only when…)

- All five gates green; PR merged to `develop`; slice tagged (`slice-N`).
- Tests green in CI; coverage of the slice's critical paths meets B.7.
- Docs updated: module README, API contract (if touched), and the field-mapping dictionary marked "migrated + reconciled".
- Status board updated; any deferred items moved to the backlog with a reason (not silently dropped).
- **Living docs current (sixth checklist item — a slice is not done until its docs are):**
  - a `docs/CHANGELOG.md` entry for the slice/commit-group (what · why · invariant/finding addressed · test delta);
  - `docs/ARCHITECTURE.md` updated when primitives, modules, or boundaries change;
  - an **ADR** in `docs/DECISIONS/` for every non-obvious decision the slice made;
  - `docs/GLOSSARY.md` extended for any new legacy→new term lineage.
  - The canonical checklist lives in the repo-root `CLAUDE.md`.

## A.5 Git & branching

- `main` = production-ready, tagged releases. `develop` = integration. `feature/slice-N-<name>` per slice; sub-branches per epic if a slice is large.
- One slice = one PR (or a small ordered stack); squash-or-rebase to keep history legible.
- Conventional commits; PR description links the slice section here and the acceptance checklist.
- The legacy repo's backup-file habit is **prohibited** — version control is the history.

## A.6 Roles in the loop

- **Claude Code** — generates the slice (code, migrations, tests, docs) within the invariants and prompt template (Part E).
- **You (Parasight)** — integrate, commit, run the gates, coordinate UAT, resolve open questions with the school.
- **Architecture/review advisor (this assistant)** — reviews PRs against the gates, refines the per-slice spec, adjudicates design questions, keeps the plan current.

---

# PART B — Engineering Invariants & Standards

## B.1 Non-negotiable invariants (the constitution)

These are derived directly from the legacy Critical/High findings. Every gate checks against them; no slice may violate them.

1. **No plaintext credentials, ever.** All identities (staff, student, parent, e-comm) hashed. No second plaintext column. (kills S-1, S-2)
2. **Authorization on every action**, server-side, via policy. Menu/UI visibility is derived from permissions, never the access control itself. (kills S-7)
3. **Secrets only in `.env`/secrets store.** Source contains no credentials, keys, or gateway passwords. (kills S-5, S-9)
4. **Referential integrity at the database.** FKs on the core graph; orphans are impossible by construction after migration. (kills D-1)
5. **Money is exact.** `DECIMAL` or integer minor units; never float. Currency arithmetic is centralised. (kills the `numRollNo float`-style money risk)
6. **Financial sequences are transaction-safe.** Receipt/voucher numbers allocated atomically inside the payment transaction with a uniqueness constraint. No read-increment-write counter rows. (kills D-2)
7. **All slow/external work is queued.** SMS, email, FCM, PDF/Excel, Tally export, payment-callback processing, year rollover — none runs synchronously in a request. (kills P-5)
8. **No public/unauthenticated cron.** Scheduling via the framework scheduler behind one authenticated system cron entry. (kills S-4)
9. **Academic year is a dimension, not duplicated data.** Year-scoped facts carry `academic_year_id`; master identities are single. (kills D-3)
10. **Structured audit on every write.** Who/what/when/old→new on auditable models; auth events captured separately and structurally. (kills U-2)
11. **utf8mb4 + InnoDB everywhere.** No latin1, no MyISAM in the target. (kills P-3, P-4)
12. **CSRF on; input validated.** Framework CSRF for web; Form Request validation on every write; no raw SQL with interpolated input. (kills S-3, S-8)

## B.2 Tech stack (pin on Slice 0; confirm before kickoff)

- **PHP 8.3+**, **Laravel 12+**, **Livewire 3 + Alpine.js**, **Tailwind CSS**.
- **DB:** MySQL 8 (default) or PostgreSQL 16 — _confirm choice in A.3 before Slice 0_; PostgreSQL gives native sequences for B.1#6 but MySQL 8 with locked allocation is fully sufficient.
- **API auth:** Laravel Sanctum.
- **Queue/scheduler:** Redis + Horizon if Redis is available; otherwise database driver + a supervised worker. _Confirm infra in A.3._
- **RBAC:** `spatie/laravel-permission` (default) or an equivalent, with domain policy classes on top.
- **Auditing:** a structured audit subsystem (package or in-house) writing to `audit_logs`.
- **Testing:** Pest or PHPUnit; **confirm one** and standardise.

## B.3 Naming conventions

- DB: `snake_case`, plural tables, singular models; surrogate `id` PKs (`unsignedBigInteger`); FKs `<entity>_id`. No Hungarian prefixes (`txt`/`num`/`dt`/`bl`).
- Status fields: enums or lookup tables, never free strings.
- A **legacy→target name map** is maintained in the field-mapping dictionary so the lineage of every column is traceable.

## B.4 Size budgets (Architecture gate thresholds)

- Controllers: thin; no business logic. Soft cap ~150 lines; an action that grows past it should delegate to a Service/Action.
- Services/Actions: single-responsibility; if it spans two domains, it's an event or a service-interface call instead.
- Livewire components: presentation + orchestration only.
- These are gate heuristics, not hard limits — the reviewer applies judgement, but the 3,890-line API controller is the explicit anti-pattern being designed out.

## B.5 API standards

- Versioned `/api/v1`; Sanctum-authenticated; per-device tokens with expiry/refresh; rate-limited; lockout on repeated failure.
- API Resource transformers for output; consistent error envelope; pagination on collections.
- Documented (OpenAPI). A **legacy-shape compatibility shim** may mirror old response bodies during the mobile-app transition (see Slice 1 / Open-Q6); the shim is explicit, versioned, and time-boxed.

## B.6 Code quality

- Static analysis (PHPStan/Larastan) at an agreed level (start at level 5–6, raise over time); style via Pint. CI fails on new violations.
- No suppression without an inline justification.

## B.7 Testing standards (per slice)

- **Unit/feature tests** for every service, action, and policy the slice introduces.
- **Authorization tests** — each policy proven to allow the intended role and deny others (authz is now enforced, so it must be tested).
- **Reconciliation tests** for any data the slice migrates (counts, totals, checksums vs legacy).
- **Concurrency tests** for sequence issuance and payment-callback idempotency (Slice 5 especially).
- **Regression/parity tests** for computed outputs that must match legacy (grading in Slice 4; outstanding/collection in Slice 5).
- Critical-path coverage target agreed at Slice 0 (suggest ≥80% on services/policies; UI excluded).

## B.8 Schema/migration standards

- Reversible migrations; idempotent seeders; no data backfill that can't be re-run.
- FKs, indexes, and charset/engine set in the same migration that creates the table.
- The ETL harness (Part C) is the _only_ path that writes migrated legacy data — no ad-hoc imports.

---

# PART C — Slice 0 Platform Spec (shared primitives)

Slice 0 builds the primitives every later slice consumes. Design intent below; Claude Code implements it inside the gates.

## C.1 Tenancy & academic-year scoping

- A real `schools` table (`school_id`) replaces the `numSchoolCode` string column. Tenant-scoped tables carry `school_id` FK.
- A global query scope (or middleware-bound tenant context) constrains reads/writes to the active school for non-super-admins.
- `academic_years` table; year-scoped facts carry `academic_year_id` FK. The "current year" is a single source of truth, not a `current_year=1` flag scattered across queries.
- **Decision to confirm (Open-Q2):** single-DB multi-tenant (recommended ≤ low-hundreds of schools) vs schema-per-tenant. The scope mechanism is built so the choice is centralised and changeable.

## C.2 Identity & RBAC base

- `users` unified; `roles`, `permissions`, `role_permission`, `model_has_roles`. Permissions scoped by `school_id` (and `academic_year_id` where relevant).
- Policy base classes per domain; a deny-by-default posture.
- Seeded role set (refined in Slice 1): Super Admin, School Admin, Accounts/Cashier, Academic Coordinator, Teacher, Admission Clerk, Store Manager, Parent, Student.

## C.3 Audit subsystem

- `audit_logs`: actor, school_id, academic_year_id, auditable type+id, action, **old→new diff (JSON)**, ip/device, timestamp.
- An auditable trait/observer records create/update/delete on opted-in models automatically.
- Auth events (login/logout/failure/ip/device) in a separate structured table (replaces `users_logs`).

## C.4 Sequence service (the D-2 fix)

- A single service issues numbered series (receipts, bus receipts, refunds, inventory, POs).
- Allocation happens **inside the caller's DB transaction** under a row lock (MySQL) or via a DB sequence (PostgreSQL), with a uniqueness constraint `(school_id, academic_year_id, series, number)`.
- Replaces every legacy counter table (`GenRecpNo`, `GenBusRecpNo`, `genrefund*`, `gen_inventory_recp_no`, `*_counter`).
- Concurrency test is part of Slice 0's DoD (parallel allocation yields no duplicates/gaps within spec).

## C.5 Money handling

- A money cast/value object (DECIMAL or integer minor units); centralised rounding and currency. No float anywhere in financial paths.

## C.6 Notification dispatcher

- One dispatcher, channels behind interfaces: `mail`, `sms`, `fcm`, `database` (in-app). Providers (SMTP, SMS gateway, FCM) are swappable adapters in `Support/Integrations`.
- Every send is a **queued job** with retry/backoff and delivery-status capture; templates are first-class; opt-out respected.

## C.7 Queue & scheduler

- Queue (Redis+Horizon or DB driver) + the framework scheduler behind **one** authenticated system cron entry.
- Job conventions: idempotent, retry-safe, dead-letter on exhaustion. The legacy daily-fee-collection HTTP cron becomes a scheduled queued job in Slice 5.

## C.8 ETL migration harness (the backbone of every data slice)

- A read-only connection to the legacy MariaDB; the legacy DB stays authoritative until each domain is cut over (read bridge).
- **Extractor → Transformer → Loader** base classes; runs in **idempotent, re-runnable batches**.
- **Data-quality profiler** (Slice 0 deliverable, runs against the real dump): orphan detection (implicit-FK joins that miss), per-year duplicate detection, mojibake/`latin1` scan, string-date parse-failure report, PK-less/backup-table exclusion list, volume report.
- **Quarantine table** for rejects with reason codes; **reconciliation reporter** (row counts + domain totals + checksums, legacy vs target).
- **Field-mapping dictionary** format + tooling (per legacy table → target table/column, type transform, default/derivation, notes). This is the contract each data slice executes against.

## C.9 UI shell

- Tailwind + Livewire base layout, navigation derived from permissions, a starter component library, and the design-token baseline (consistency the ~1,132 legacy views lacked). See the frontend-design conventions at build time.
  **Slice 0 Definition of Done:** a deployable skeleton where a seeded super-admin logs in; an authorized action writes an audit diff; the sequence service passes a concurrency test; a sample queued job runs via the scheduler; the notification dispatcher sends through a stub adapter; and the ETL harness profiles the legacy dump and emits a data-quality report. **No business features yet.**

---

# PART D — Slice-by-Slice Master Plan

Each slice lists: **objective · work items · target-schema intent · data-migration scope · business rules to preserve · acceptance criteria · review focus · depends-on / blocked-by**. Schema intent is described, not coded.

## Slice 0 — Foundation Platform & Migration Harness — **L**

- **Objective:** stand up the platform and the migration backbone (Part C).
- **Work items:** repo + CI/CD + environments + secrets; Laravel 12 modular skeleton (`Domain/` + `Support/`); Sanctum + session auth scaffolding; RBAC base; audit subsystem; **sequence service**; money cast; notification dispatcher (stub adapters); queue + scheduler (one cron); tenancy + academic-year scoping; **ETL harness + data-quality profiler + field-mapping tooling**; logging/observability baseline; Tailwind/Livewire shell + design tokens.
- **Data-migration scope:** none (harness + profiling report only).
- **Acceptance:** Part C DoD.
- **Review focus:** Architecture (module boundaries), Security (no secrets, CSRF, hashing scaffolding), Schema (sequence + audit tables correct).
- **Depends-on:** none. **Blocked-by:** confirm B.2 stack choices (DB engine, queue infra, test framework).

## Slice 1 — Identity, Access & Organisation — **L**

- **Objective:** unified identity, RBAC, org structure; close the credential + authz Criticals.
- **Work items:** `schools`, `academic_years`, `boards`, `designations` + CRUD; unified `users`; **hashed credentials for all identity types**; Sanctum tokens (per-device, expiry, rate-limit, lockout); structured auth events; reconcile the **three legacy permission schemes** (`users` flags + `user_master` serialized menus + `externaluser_master` rows + `user_authorisations` modules) into one RBAC model; produce the **permission-reconciliation mapping** as a reviewed deliverable; optional legacy-shape API shim (Open-Q6).
- **Target-schema intent:** `schools`, `academic_years`, `boards`, `designations`, `users`, `roles`, `permissions`, pivots, `auth_events`.
- **Data-migration scope:** migrate `school_master` (~67), `years_master`, `users` (~457, already bcrypt → carry hashes), `user_master`/`externaluser_master`/`user_authorisations` → roles/permissions. **Student/parent credentials** (`username_password_student`, plaintext) → hash on load and force first-login reset (or hash-in-place + reset campaign).
- **Business rules to preserve:** master-admin vs location-admin scoping; per-year authorisation semantics; internal/external user distinction.
- **Acceptance:** every legacy role maps to a new role with **no privilege drift** (escalation/loss proven by tests); all staff log in; API issues tokens; auth events audited; school/year scoping enforced.
- **Review focus:** Security (gate 4 in full), Acceptance (privilege-drift proof).
- **Depends-on:** Slice 0. **Blocked-by:** Open-Q2 (tenancy), Open-Q6 (shim).

## Slice 2 — Student Information (identity collapse) — **XL**

- **Objective:** one canonical student identity; normalise the 220-column god table; the hardest data problem.
- **Work items:** `students` (identity/demographics) + `student_enrolments` (student × year × class × division × roll); split guardians/contacts/addresses/documents/medical/transport-link into focused tables; GR/roll allocation service (via Sequence service where numbered); port `StudentFieldPermission`; build the read-bridge so downstream legacy domains still resolve students.
- **Target-schema intent:** `students`, `student_enrolments`, `student_guardians`, `student_contacts`, `student_addresses`, `student_documents`, `student_medical`, `student_transport_assignments`.
- **Data-migration scope (the crux):** collapse per-year duplicated `student_master` rows (+`student`, excluding `student_master_30_06_2023`) into one identity + many enrolments; **matching key resolution** (blocked on Open-Q1); orphan quarantine; reconciliation by per-year and per-school counts; document/photo migration (`student_master_documents` ~2.7k, `student_photo`).
- **Business rules to preserve:** GR uniqueness; school-left lifecycle (`blSchoolLeft`/`dtSchoolLeft`); per-year roll assignment; field-level edit permissions.
- **Acceptance:** student counts reconcile per year/school; **zero orphaned enrolments**; identity collapse verified against a sampled cohort across ≥3 years; GR uniqueness enforced by constraint.
- **Review focus:** Schema (normalisation + FKs), Acceptance (reconciliation is the gate).
- **Depends-on:** Slices 0–1. **Blocked-by:** **Open-Q1 (student identity key) — hard blocker.**

## Slice 3 — Academic Structure & Admissions — **L**

- **Objective:** the academic scaffold + the admissions funnel.
- **Work items:** standards/divisions/sections/subjects/subject-definitions/`staff_std_subject`; admissions pipeline (general/CBSE/SSC/pre-primary) forms → scrutiny → activation → **conversion to enrolment**; admission fees + installments; board variants.
- **Target-schema intent:** `standards`, `divisions`, `sections`, `subjects`, `subject_definitions`, `staff_subject_assignments`; `admission_forms` (+ board-variant detail), `admission_scrutiny`, `admission_form_activations`, `admission_fees`, `admission_fee_installments`.
- **Data-migration scope:** subject definitions (`subject_definition` ~6.8k, `subject_definition_category` ~282k), staff-subject (~9.3k); admission form history per board; exclude dated backup tables.
- **Business rules to preserve:** per-board/per-window form availability; age criteria validation (`age_criteria_master`); fee-gating before final submission; scrutiny → activation → enrolment state machine.
- **Acceptance:** a test applicant traverses the full funnel into a real enrolment; subject scaffold reconciles; board variants behave per confirmed rules.
- **Review focus:** Architecture (admissions state machine), Acceptance (funnel parity).
- **Depends-on:** Slices 0–2. **Blocked-by:** Open-Q4 (admissions state machine), partial Open-Q3 (boards).

## Slice 4 — Attendance, Examinations & Report Cards — **XL**

- **Objective:** the most functionally complex domain; grade-computation parity is the bar.
- **Work items:** attendance + staff register; exam masters/timetables; marks entry (internal + term); **grading engine** (scholastic/co-scholastic, ICSE variants); descriptive remarks; **report-card + result-statement generation per board template**; exam result analysis; a **grade-parity harness** (new vs legacy for sampled students).
- **Target-schema intent:** `attendance`, `staff_daily_register`, `exams`, `exam_timetables`, `marks`, `internal_marks`, `descriptive_remarks`, `grading_schemes`, `grade_bands`, `report_card_templates`, `result_analyses`.
- **Data-migration scope:** `student_attendance(_display)`, `staff_daily_register` (~69k), `student_marks`/`student_internal_marks`/`student_internal_exams`, `student_descriptive_remarks` (~18k), grading config (`grade_*`, `grading_system_parent/child`).
- **Business rules to preserve:** grade boundaries per scheme; co-scholastic graded separately; board-specific report-card layout; marks-entry lock/publish lifecycle; holiday exclusion in attendance.
- **Acceptance:** **recomputed grades match legacy** for a sampled cohort per board (parity harness green); report cards render per board template to stakeholder satisfaction; attendance reconciles.
- **Review focus:** Acceptance (grade parity), Architecture (grading engine extensibility).
- **Depends-on:** Slices 0–3. **Blocked-by:** **Open-Q3 (authoritative board grading/report-card rules) — hard blocker for fidelity.**

## Slice 5 — Fees, Finance & Transport Fees — **XL (money-critical)**

- **Objective:** the financial subsystem, rebuilt for integrity; the highest-exposure slice.
- **Work items:** fee structures/labels/installments; **transaction-safe receipt issuance** (Sequence service); collection (cash/cheque/PDC/online); **CCAvenue + PayU behind a gateway abstraction with idempotent callbacks** (idempotency keys, auto-receipt on confirmed callback); fines, refunds (incl. bus/invoicing), advances, outstanding/missed-payment tracking; bus fees + bus receipts; **Tally export as a queued job**; **daily collection as a scheduled queued job** (replaces the public HTTP cron).
- **Target-schema intent:** `fee_structures`, `fee_heads`, `fee_installments`, `fee_receipts` (+ items), `pdc_cheques`, `cheque_dishonours`, `fee_refunds`, `fee_advances`, `outstanding_balances` (derived), `payments`, `payment_callbacks`, `bus_fee_*`, `tally_exports`.
- **Data-migration scope:** receipt history (`RegFeeRecp` + `_pdc`, excluding `RegFeeRecp_old`), bus receipts (`RegBusFeeRecp` + `_pdc`), refunds, fines (`fine_master`), advances (`fees_paid_in_advance`), outstanding (`outstanding_data`, PK-less → rebuild), payment records (`payment_info`/`payment_mode`); **migrate with receipt-number uniqueness preserved**; **recompute outstanding/collection and dual-run reconcile to legacy reports.**
- **Business rules to preserve:** sequential receipt numbering per series/section/year/school; PDC lifecycle (recorded → presented → cleared/dishonoured + charges); refund/advance adjustment logic; Tally head mapping (`tally_fee_heads`).
- **Acceptance:** **concurrency test proves no duplicate/skipped receipt numbers**; payment-callback **idempotency** proven (replayed callback ⇒ one receipt); **dual-run financial reconciliation matches legacy** (collection + outstanding) within zero tolerance; cashier UAT sign-off; documented **freeze window + manual-receipt fallback**.
- **Review focus:** Security + Acceptance + Schema, all in full; this slice gets the most scrutiny.
- **Depends-on:** Slices 0–2 (and 3 for class-based fees); payment integrations. **Blocked-by:** Open-Q5 (gateways/refund policy/Tally scope), Open-Q9 (cutover calendar).

## Slice 6 — Communication, Online Exam & Online Learning — **L**

- **Objective:** notifications at scale + the high-volume online-exam domain + live learning.
- **Work items:** announcements/homework/messaging via the **unified notification service** (SMS/email/FCM, delivery status, read tracking, message-desk threads); online-exam delivery + auto-grading **with archival/partitioning for the 3.26M-row answer dataset**; video lectures + Zoom integration (adapter).
- **Target-schema intent:** `notifications`, `notification_recipients` (read state), `messages`/`conversations`, `homework`; `online_tests`, `test_questions`, `test_attempts`, `attempt_answers` (partitioned/archived), `online_results`; `video_lectures`, `zoom_sessions`.
- **Data-migration scope:** communication/announcement history, `notification_read`, homework; **online-test answers (~3.26M) — live vs cold-archive decision (Open-Q8)**; `zoomsessions` (~1.8k), `videolectures` (~1.4k).
- **Business rules to preserve:** audience targeting (class/division/student); FCM decoupled from the request path (homework save no longer fails if FCM fails); auto-grade correctness.
- **Acceptance:** notification delivery + read-tracking parity; FCM failure no longer blocks saves; online-exam attempt + auto-grade verified; large dataset migrated/archived per decision with reconciliation.
- **Review focus:** Performance (partitioning/archival), Architecture (notification service, extractable later).
- **Depends-on:** Slices 0–2 (audience), notification platform from Slice 0. **Blocked-by:** Open-Q8 (online-exam history).

## Slice 7 — Inventory/Store/Procurement, Library & Public CMS — **M (parallelisable)**

- **Objective:** the semi-independent commerce + content domains.
- **Work items:** store catalogue/cart/orders/fulfilment + checkout (payments); procurement (POs/vendors/stock/inventory) + inventory receipt numbering (Sequence service); library; public CMS (careers/events/feedback/sliders/pages).
- **Target-schema intent:** `products`, `product_categories`, `carts`, `orders`, `order_items`, `order_fulfilments`; `purchase_orders`, `purchase_order_items`, `vendors`, `stock_items`, `stock_movements`; `books`, `library_subjects`, `elibrary_files`; `cms_pages`, `careers`, `events`, `feedback`, `sliders`.
- **Data-migration scope:** `products`, `orders`, `order_fulfillment`, `stock_activity` (~110k), `purchase_orders`, `vendors`; library + CMS content.
- **Business rules to preserve:** stock-ledger integrity; PO lifecycle; store checkout via the payment abstraction; e-comm user linkage.
- **Acceptance:** stock ledger reconciles; a store order completes end-to-end through checkout; CMS renders public pages.
- **Review focus:** Schema (stock ledger), Acceptance (order flow).
- **Depends-on:** Slices 0–1 (+ payments for checkout). **Parallelisable** after Slice 2 is verified.

## Cross-cutting — Reporting & Analytics consolidation pass

- Each slice ships its core reports inline. A final pass builds cross-domain dashboards (consolidated/360°/strength), scheduled report delivery (queued), and self-service/parameterised reporting. ID-card printing (student + user) folds into the relevant slices.

## D.x Recommended order

`0 → 1 → 2 → 3 → 4 → 5 → 6 → 7`, with **Slice 7 and parts of Slice 6 parallelisable after Slice 2 is verified**. **Finance (5) must never precede a verified Students (2).**

---

# PART E — Claude Code Working Agreement

This part keeps Step 4 generation consistent and on-guardrail. Each slice is kicked off with the template below.

## E.1 Slice-kickoff prompt template (reuse per slice)

```
ROLE: You are implementing ONE slice of the eSchoolPlus Laravel 12 rebuild.

CONTEXT (attach):
- The approved Blueprint and this Master Implementation Plan.
- The field-mapping dictionary for this slice's tables.
- The merged code from prior slices (the platform primitives already exist — use them).

SCOPE: Implement exactly Slice <N> — <name>, per Part D.<N>. Do not implement other slices.

NON-NEGOTIABLE INVARIANTS (Part B.1) — these are hard requirements:
- No plaintext credentials; hash all identities. No secrets in source (use .env/config).
- Authorize every action via a policy (deny by default). CSRF on; validate every write.
- FKs on the core graph; utf8mb4 + InnoDB; DATE/DECIMAL types; no float money.
- Financial sequences allocated transaction-safe via the Shared Sequence service (no counter rows).
- All slow/external work goes through queued jobs. No public/unauthenticated cron.
- Academic year is a dimension (academic_year_id); do not duplicate master rows per year.
- Structured audit on writes (use the Shared audit subsystem).

USE THE PLATFORM (Part C): reuse RBAC, Audit, Sequence, Money, Notification dispatcher, Queue,
tenancy/year scoping, and the ETL harness. Do NOT re-implement these.

DELIVER:
- Code in the correct Domain/<X>/ module(s); migrations (reversible); seeders (idempotent).
- Tests: services, policies (allow + deny), reconciliation for migrated data, concurrency where relevant.
- A short module README and any API-contract updates.
- An updated field-mapping dictionary marking migrated tables.

CONSTRAINTS:
- No dated backup files, no commented-out code, no dd()/var_dump, no Hungarian notation.
- Stay within the size budgets (Part B.4); push logic into Actions/Services, not controllers.
- If a business rule is ambiguous, STOP and list it as an open question — do not guess.

OUTPUT: one feature branch, one PR, mapped to the Part D acceptance criteria for this slice.
```

## E.2 Anti-drift mechanisms

- **The invariants travel with every prompt** (E.1) — drift usually starts when guardrails are assumed rather than restated.
- **Ambiguity halts, not guesses** — Claude Code surfaces unclear business rules as open questions rather than inventing behaviour (this is how hidden rules in the 948 backup forks get caught, R4).
- **Gates review the diff, not the vibe** — the five checklists (A.2) are run literally against each PR.
- **The platform is built once** — later slices consume Part C primitives; re-implementing them is an Architecture-gate failure.
- **Parity harnesses are code, not opinion** — grading (Slice 4) and finance (Slice 5) must prove equivalence to legacy with tests, not assertions.

## E.3 What "good" looks like per PR

- Small enough to review in one sitting (stack PRs if a slice is large).
- Every acceptance criterion in Part D.<N> maps to a passing test or a demoed UAT step.
- Reconciliation report attached for any migrated data.
- No invariant violated; no gate item unchecked.

---

# PART F — Tracking Artifacts

## F.1 Open-Questions Register (resolve before the dependent slice's DoR)

| #   | Question                                                                        | Blocks         | Owner                  | Status |
| --- | ------------------------------------------------------------------------------- | -------------- | ---------------------- | ------ |
| Q1  | Student identity key across years/schools (GR? composite?)                      | **Slice 2**    | School + Parasight     | ☐ Open |
| Q2  | Multi-tenant SaaS goal vs current ~67-school single-DB                          | Slice 0/1      | Parasight              | ☐ Open |
| Q3  | Authoritative board grading/report-card rules (CBSE/ICSE/SSC/state/pre-primary) | **Slice 4**    | School academics       | ☐ Open |
| Q4  | Real admissions state machine (scrutiny stages, approvals, fee-gating)          | Slice 3        | School admissions      | ☐ Open |
| Q5  | Payment gateways in scope; refund-approval policy; Tally-only accounting?       | Slice 5        | School accounts        | ☐ Open |
| Q6  | Mobile app: adopt new API contract, or keep legacy-shape shim (how long)?       | Slice 1        | Parasight + app vendor | ☐ Open |
| Q7  | Data retention/erasure/consent (DPDP-style) scope                               | Slice 1/5 (P2) | School + legal         | ☐ Open |
| Q8  | Online-exam history: migrate ~3.26M rows live or cold-archive?                  | Slice 6        | Parasight              | ☐ Open |
| Q9  | Finance cutover academic-year boundary (freeze window)                          | Slice 5        | School + Parasight     | ☐ Open |

**Also confirm before Slice 0 (B.2):** DB engine (MySQL 8 / PostgreSQL 16), queue infra (Redis+Horizon / DB driver), test framework (Pest / PHPUnit).

## F.2 Slice Status Board

| Slice | Name                                       | Complexity | State         | Tag |
| ----- | ------------------------------------------ | ---------- | ------------- | --- |
| 0     | Foundation Platform & Migration Harness    | L          | ✅ Done — merged to `develop` | `slice-0` |
| 1     | Identity, Access & Organisation            | L          | ✅ Done — merged to `develop` | `slice-1` |
| 2     | Student Information (identity collapse)    | XL         | ✅ Done — 5 gates green, merged to `develop` | `slice-2` |
| 3     | Academic Structure & Admissions            | L          | ◐ In progress (`feature/slice-3-academics-admissions`) — build-to-halt-(a) | —   |
| 4     | Attendance, Examinations & Report Cards    | XL         | ☐ Not started | —   |
| 5     | Fees, Finance & Transport Fees             | XL         | ☐ Not started | —   |
| 6     | Communication, Online Exam & Learning      | L          | ☐ Not started | —   |
| 7     | Inventory/Store/Procurement, Library & CMS | M          | ☐ Not started | —   |
| —     | Reporting & Analytics consolidation        | —          | ☐ Not started | —   |

## F.3 Field-Mapping Dictionary process

- One sheet per legacy table in a slice: `legacy_table.legacy_column → target_table.target_column`, type transform, default/derivation, notes (e.g. "varchar date → DATE", "float money → DECIMAL minor units", "drop — backup table").
- Reviewed as part of the slice's Definition of Ready; marked "migrated + reconciled" at Definition of Done.
- Backup tables to exclude up front: `student_master_30_06_2023`, `category_master_old`, `RegFeeRecp_old`, `pre_primary_admission_form_19-10-2022`, and any other `*_old`/dated tables surfaced by the Slice 0 profiler.

---

## Next action

1. **Confirm the three Slice 0 stack choices** (DB engine, queue infra, test framework).
2. **Open the Open-Questions Register with the school** — prioritise **Q1** (blocks Slice 2) and **Q3** (blocks Slice 4 fidelity).
3. On confirmation, **kick off Slice 0** with the Part E.1 prompt — it carries no business-rule ambiguity and can start immediately while Q1–Q9 are being answered in parallel.
   _End of Master Implementation Plan — planning artifact. Application code and migrations are produced by Claude Code per slice, inside the five review gates._
