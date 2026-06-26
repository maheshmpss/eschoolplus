# eSchoolPlus — Slice 1 Field-Mapping Dictionary

**Slice:** 1 — Identity, Access & Organisation
**Companion to:** Modernization Blueprint + Master Implementation Plan (Part F.3)
**Purpose:** the legacy→target, column-by-column migration contract for Slice 1. Satisfies the slice's **Definition of Ready** (A.3). Claude Code executes against this through the ETL harness; reviewers check migrated data against it at the Acceptance gate.
**Status:** 🟢 **Partially executed — identity + access loaded & reconciled (2026-06-25).** _One section per legacy table._

> **Planning artifact.** This document maps columns and records transforms/decisions. It contains **no** migration code. The actual migrations and ETL loaders are produced by Claude Code per the Master Plan, inside the five gates.

### Load status (2026-06-25)

| Legacy table → target | Status | Result |
| --- | --- | --- |
| `board` → `boards` | ✅ migrated + reconciled | 3 → 2 (ICSE de-duped) |
| `designation_master` → `designations` | ✅ migrated + reconciled | 25 |
| `school_master` → `schools` | ✅ migrated + reconciled | 34 → 7 (per-year rows collapsed) |
| `users` → `users` (+ `staff_profiles`) | ✅ migrated + reconciled | 252 users, 249 staff profiles; bcrypt carried, `password_text` dropped |
| Role derivation (§5c/§4a) + permission catalogue (§6–8) | ✅ migrated + reconciled | 251 roles assigned, 1 no-role; **0 drift** (post-load proof: 252/252 match, 0 escalation, 0 loss) |
| `years_master` → `academic_years` | ☐ deferred | not required for identity load; avoids `is_current` conflict (separate step) |
| `externaluser_master`, `user_authorisations` (16 unresolved) | ◐ Slice 2: analysed, load gated | `identity:analyze-external-grants` presents the **253 new permissions** a load would mint (232 resolvable users, 87 unresolved) for review — halt-point 1; no grant written. See `eSchoolPlus_Slice2_External_Grant_Review.md` |
| `username_password_student` → `student_credentials` | ✅ Slice 2: migrated + reconciled | `identity:load-student-credentials` — resolve `numStudentID` → student, hash + force-reset; deny-direction quarantine (no-student / cross-school-ambiguous / dup-username); plaintext never stored |

Flagged/quarantined users for school sign-off: see **`eSchoolPlus_Slice1_Quarantine_Review.md`** (defaults stand until answered).

---

## How to read this

Each legacy table has a header (row volume, charset, engine, target, include/exclude) and a column table:

| Legacy column | Legacy type | → Target | Target type | Transform / derivation | Notes / status |

**Status legend:** ☐ mapped (planned) · ◐ needs decision (see flag) · ✅ migrated + reconciled (set at DoD).
**Type transforms (recurring):** `varchar date → DATE/DATETIME`; `latin1 → utf8mb4 (+ mojibake repair)`; `int magic-flag → enum/role`; `numSchoolCode (legacy join key) → resolve to schools.id FK`.

## Assumptions (confirm at Slice 0 kickoff — B.2)

- Target DB: **MySQL 8 / utf8mb4** (mapping is engine-agnostic; only sequence/identity mechanics differ for PostgreSQL).
- Surrogate `id` (`unsignedBigInteger`, auto) on every target table; legacy numeric IDs preserved as `legacy_*` columns **only where needed for join-back during migration**, then droppable post-cutover.
- All target tables: InnoDB, utf8mb4, `created_at`/`updated_at` timestamps.

---

## Data-quality flags surfaced for Slice 1 (feed the Slice 0 profiler / quarantine)

| #   | Flag                                                                                                                                                                           | Evidence       | Handling                                                                                                                            |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| F1  | **Join-key type mismatch:** `users.numSchoolCode` is `varchar(100)` but `school_master.numSchoolCode` is `int(11)`.                                                            | schemas        | Normalise to int during transform; resolve to `schools.id` FK; quarantine non-numeric/blank school codes.                           |
| F2  | **`board` reference data dirty:** rows = `(1,SSC) (2,ICSE) (3,ICSE)` — duplicate ICSE, **no CBSE row** (CBSE handled via separate admission controllers, not the board table). | `board` data   | De-duplicate on load; confirm authoritative board list (ties to **Open-Q3**); decide CBSE representation.                           |
| F3  | **`user_authorisations` effectively unpopulated** (module-level scheme barely used).                                                                                           | row scan       | Confirm during extract; if empty, the 3-scheme reconciliation reduces to `user_master` + `externaluser_master` + the `users` flags. |
| F4  | **Plaintext `users.password_text`** alongside bcrypt `users.password`.                                                                                                         | schema         | **Do not migrate `password_text`.** Drop it. (Invariant B.1#1.)                                                                     |
| F5  | **No legacy `roles` table:** `users.role_id` is a magic int, not an FK. Real role is derived from `role_id` + `master_admin` + `location_admin` + `user_type`.                 | 166-table list | Build a role-derivation rule (below); confirm `role_id` semantics with stakeholders.                                                |
| F6  | **String/loose-typed audit fields:** `users_activity.created_at varchar(200)`; `users_logs.login/logout varchar`.                                                              | schemas        | Parse to DATETIME on load; quarantine unparseable.                                                                                  |
| F7  | **`numSchoolCode` stored on `users` as the only tenancy link**, and `school_master` itself carries `txtYear` (school rows duplicated per year — verify).                       | schemas        | Collapse to one `schools` row per real school; map year-scoped school attributes (if any) separately.                               |

---

## 1. `school_master` → `schools` (+ `school_settings`)

**Volume:** ~67 (AUTO_INCREMENT). **Charset:** latin1. **Include:** yes. **Note:** split identity from finance/print settings to avoid re-introducing a wide table.

| Legacy column                                                           | Legacy type  | → Target                                   | Target type      | Transform / derivation                                                                       | Notes / status                                     |
| ----------------------------------------------------------------------- | ------------ | ------------------------------------------ | ---------------- | -------------------------------------------------------------------------------------------- | -------------------------------------------------- |
| school_master_id                                                        | int          | schools.legacy_school_master_id            | bigint           | preserve for join-back                                                                       | drop post-cutover · ☐                              |
| numSchoolCode                                                           | int          | schools.legacy_school_code                 | int (unique)     | tenancy join key for all other tables                                                        | the canonical legacy linker · ☐                    |
| numSchoolID                                                             | int          | —                                          | —                | confirm vs numSchoolCode; likely redundant                                                   | ◐ confirm                                          |
| txtSchoolName                                                           | varchar(300) | schools.name                               | varchar          | latin1→utf8mb4                                                                               | ☐                                                  |
| txtRegistrationNo1/2/3                                                  | varchar      | schools.registration_no_1/2/3              | varchar          | —                                                                                            | keep 3 or normalise to a child table — confirm · ◐ |
| txtAddress                                                              | varchar(500) | schools.address                            | varchar          | —                                                                                            | ☐                                                  |
| txtPhoneNo                                                              | varchar(50)  | schools.phone                              | varchar          | —                                                                                            | ☐                                                  |
| txteMailID                                                              | varchar(100) | schools.email                              | varchar          | —                                                                                            | ☐                                                  |
| txtWebSite                                                              | varchar(200) | schools.website                            | varchar          | —                                                                                            | ☐                                                  |
| txtPrefix                                                               | varchar(100) | schools.code_prefix                        | varchar          | used in GR/receipt prefixes                                                                  | ☐                                                  |
| txtLogoFile / stamp / principal_signature / idcard_file / txtReportFile | varchar      | school_settings.\* (file refs)             | varchar          | move files to storage; store path                                                            | media migration · ☐                                |
| txtYear                                                                 | varchar(100) | —                                          | —                | **F7:** per-year school rows → collapse to one school                                        | dedup key · ◐                                      |
| society_name, sub_heading, principal_title, principal_designation       | varchar      | schools.\*                                 | varchar          | latin1→utf8mb4                                                                               | ☐                                                  |
| school_start_date, school_end_date                                      | date         | schools.session_start/end                  | DATE             | already DATE                                                                                 | ☐                                                  |
| default_school                                                          | int          | schools.is_default                         | boolean          | int→bool                                                                                     | ☐                                                  |
| txtRegistrationNo_RegionalLanguage                                      | varchar(50)  | schools.registration_no_regional           | varchar          | utf8mb4 critical (regional script)                                                           | ☐                                                  |
| numStandardFrom, numStandardTo                                          | int          | schools.standard_from/to                   | int              | —                                                                                            | ☐                                                  |
| cheque_dishonoured_charges_school_fee/bus_fee                           | int          | school_settings.\*                         | DECIMAL          | int→DECIMAL (money)                                                                          | **finance setting → Slice 5 consumes** · ☐         |
| remark_in_fee_receipt                                                   | varchar(500) | school_settings.fee_receipt_remark         | text             | —                                                                                            | ☐                                                  |
| late_fee_charges, late_fee_after_days                                   | varchar(50)  | school_settings.late_fee_amount/after_days | DECIMAL/int      | string→typed                                                                                 | ☐                                                  |
| bank_name_for_tally, account_no                                         | varchar      | school_settings.tally_bank_name/account_no | varchar          | —                                                                                            | Slice 5 (Tally) · ☐                                |
| **app_id, secret_key**                                                  | varchar(200) | —                                          | —                | **F4-class: secret in data.** Do NOT migrate to a data column; move to secrets store/config. | **security** · ◐                                   |
| index_no                                                                | varchar(50)  | schools.index_no                           | varchar          | —                                                                                            | ☐                                                  |
| board_id                                                                | int          | schools.board_id                           | bigint FK→boards | resolve via board map (F2)                                                                   | ☐                                                  |
| created_at / updated_at                                                 | timestamp    | schools.created_at/updated_at              | timestamp        | —                                                                                            | ☐                                                  |

## 2. `years_master` → `academic_years`

**Volume:** ~17. **Charset:** latin1. **Include:** yes. **Note:** becomes the single source of "current year" (replaces scattered `current_year=1` flags and `txtYear` strings).

| Legacy column                   | Legacy type | → Target                      | Target type | Transform / derivation                  | Notes / status                     |
| ------------------------------- | ----------- | ----------------------------- | ----------- | --------------------------------------- | ---------------------------------- |
| years_master_id                 | int         | academic_years.legacy_id      | bigint      | join-back for every `txtYear` reference | critical linker · ☐                |
| txtYear                         | varchar(7)  | academic_years.label          | varchar     | e.g. "201819" → display "2018-19"       | the value stamped on 59 tables · ☐ |
| txtYearString                   | int         | academic_years.year_start     | int         | starting calendar year                  | ☐                                  |
| txtNextYear / txtNextYearString | varchar/int | —                             | —           | derivable from ordering                 | drop · ◐                           |
| current_year                    | tinyint     | academic_years.is_current     | boolean     | exactly one true (enforce)              | ☐                                  |
| admission_form_year             | int         | academic_years.admission_year | int         | —                                       | Slice 3 · ☐                        |
| krita_shoppee_year              | int         | academic_years.store_year     | int         | store/e-comm year (Slice 7)             | confirm meaning · ◐                |
| cbse_academic_year              | int         | academic_years.cbse_year      | int         | —                                       | ties Open-Q3 · ☐                   |
| visibility                      | int         | academic_years.is_visible     | boolean     | —                                       | ☐                                  |
| created_at                      | timestamp   | created_at                    | timestamp   | —                                       | ☐                                  |

## 3. `board` → `boards`

**Volume:** 3 rows (dirty — F2). **Include:** yes, **after de-dup**.

| Legacy column | Legacy type  | → Target         | Target type | Transform / derivation                                     | Notes / status                                            |
| ------------- | ------------ | ---------------- | ----------- | ---------------------------------------------------------- | --------------------------------------------------------- |
| board_id      | int          | boards.legacy_id | bigint      | join-back                                                  | ☐                                                         |
| board_name    | varchar(100) | boards.name      | varchar     | de-dup ICSE(2)/ICSE(3); add CBSE if confirmed (F2/Open-Q3) | remap school_master.board_id refs to the surviving id · ◐ |

## 4. `designation_master` → `designations`

**Volume:** small. **Charset:** utf8mb4 (already clean). **Include:** yes.

| Legacy column         | Legacy type  | → Target               | Target type                    | Transform / derivation                    | Notes / status |
| --------------------- | ------------ | ---------------------- | ------------------------------ | ----------------------------------------- | -------------- |
| designation_master_id | int          | designations.legacy_id | bigint                         | join-back                                 | ☐              |
| designation           | varchar(100) | designations.name      | varchar                        | e.g. CO-ORDINATOR, CLASS TEACHER, TEACHER | ☐              |
| designation_type      | varchar(50)  | designations.type      | enum('teaching','nonteaching') | string→enum                               | ☐              |
| created_at            | timestamp    | created_at             | timestamp                      | —                                         | ☐              |

## 5. `users` → `users` (+ `staff_profiles`) + role assignment

**Volume:** ~457. **Charset:** latin1. **Include:** yes. **Note:** split lean auth identity (`users`) from the staff HR profile (`staff_profiles`); derive role from flags (F5).

### 5a. Auth identity → `users`

| Legacy column                           | Legacy type  | → Target                                 | Target type       | Transform / derivation                                                    | Notes / status            |
| --------------------------------------- | ------------ | ---------------------------------------- | ----------------- | ------------------------------------------------------------------------- | ------------------------- |
| user_id                                 | int          | users.legacy_user_id                     | bigint            | join-back (referenced by user_master, authorisations, logs)               | ☐                         |
| email                                   | varchar(60)  | users.email                              | varchar           | latin1→utf8mb4; lowercase; uniqueness check                               | quarantine dup/blank · ◐  |
| fullname                                | varchar(100) | users.name                               | varchar           | —                                                                         | ☐                         |
| username                                | varchar(50)  | users.username                           | varchar           | unique                                                                    | ☐                         |
| password                                | varchar(100) | users.password                           | varchar (hash)    | **carry bcrypt hash as-is** (Laravel verifies bcrypt)                     | ✅ no rehash needed · ☐   |
| **password_text**                       | varchar(100) | —                                        | —                 | **DROP — never migrate** (B.1#1 / F4)                                     | **security** · ☐          |
| authKey                                 | varchar(100) | users.remember_token                     | varchar           | —                                                                         | ☐                         |
| profile_pic                             | varchar(200) | users.avatar_path                        | varchar           | move file to storage                                                      | ☐                         |
| numSchoolCode                           | varchar(100) | users.school_id                          | bigint FK→schools | resolve via legacy_school_code (F1: cast/clean)                           | quarantine unresolved · ◐ |
| account_status                          | int          | users.is_active                          | boolean           | 1→true                                                                    | ☐                         |
| user_type                               | varchar(10)  | (role derivation)                        | —                 | 'internal'/'external' → feeds role + a `users.user_type` enum if retained | ☐                         |
| role_id / master_admin / location_admin | int/tinyint  | (role derivation, 5c)                    | —                 | derive role; not stored as raw flags                                      | ☐                         |
| show_dashboard                          | tinyint      | users.show_dashboard                     | boolean           | or fold into a permission                                                 | ◐                         |
| board_id                                | int          | users.board_id                           | bigint FK→boards  | nullable                                                                  | ☐                         |
| standard / division                     | int/varchar  | staff_profiles.\* or teaching assignment | —                 | class-teacher linkage → confirm vs Academics (Slice 3)                    | ◐                         |
| created_at                              | timestamp    | users.created_at                         | timestamp         | —                                                                         | ☐                         |

### 5b. Staff HR profile → `staff_profiles` (1:1 with users where staff)

| Legacy column                                                     | → Target                                          | Transform                                                   | Notes         |
| ----------------------------------------------------------------- | ------------------------------------------------- | ----------------------------------------------------------- | ------------- |
| staff_designation                                                 | staff_profiles.designation_id                     | resolve to designations FK                                  | string→FK · ☐ |
| staff_qualification                                               | staff_profiles.qualification                      | utf8mb4                                                     | ☐             |
| staff_address                                                     | staff_profiles.address                            | —                                                           | ☐             |
| staff_phone_no / staff_res_no / staff_father_no                   | staff_profiles.phone/residence_phone/father_phone | —                                                           | ☐             |
| staff_aadhar_no / staff_pan_no                                    | staff_profiles.aadhar_no/pan_no                   | **PII** — flag for encryption-at-rest + retention (Open-Q7) | ◐             |
| staff_dob                                                         | staff_profiles.date_of_birth                      | DATE (already)                                              | ☐             |
| staff_marital_status / staff_caste / staff_sub_caste / staff_type | staff_profiles.\*                                 | enums/lookups where bounded                                 | ☐             |

### 5c. Role derivation rule (flags → RBAC role) — **the heart of Slice 1**

Legacy has **no roles table** (F5). Derive the seeded role per user from the flag combination, then assign via `model_has_roles`:

| Condition (legacy)                                    | Derived role (target)                             |
| ----------------------------------------------------- | ------------------------------------------------- |
| `master_admin = 1`                                    | **Super Admin**                                   |
| `location_admin = 1` (not master)                     | **School Admin** (scoped to `school_id`)          |
| `user_type='internal'` + teaching designation         | **Teacher**                                       |
| `user_type='internal'` + accounts/cashier designation | **Accounts/Cashier**                              |
| `user_type='internal'` + admission designation        | **Admission Clerk**                               |
| `user_type='external'`                                | **External User** (mapped to a constrained role)  |
| residual `role_id` values                             | **confirm mapping with stakeholders** before load |

> **Deliverable (Slice 1 DoR):** a confirmed `role_id` → role lookup. Until confirmed, residual `role_id`s quarantine rather than guess (E.2 "ambiguity halts").

## 6–8. Permission reconciliation: `user_master` + `externaluser_master` + `user_authorisations` → `permissions` / `role_permission`

The three legacy schemes collapse into **one** Spatie-style `permissions` + `role_permission` (+ per-user overrides only where unavoidable). The dictionary records the _source_ of each grant; the _target_ is a permission string per domain action (e.g. `fees.receipt.create`, `students.view`).

### 6. `user_master` (serialized menu blobs)

| Legacy column        | Type | Meaning                          | Target handling                                                                     | Status                               |
| -------------------- | ---- | -------------------------------- | ----------------------------------------------------------------------------------- | ------------------------------------ |
| user_id              | int  | owner                            | resolve to users.id                                                                 | ☐                                    |
| menu_master          | text | serialized top-level menu grants | **parse** serialized blob → set of menu codes → map each menu code to permission(s) | ◐ build the menu-code→permission map |
| submenu_master       | text | serialized submenu grants        | parse → permissions                                                                 | ◐                                    |
| sub_sub_master       | text | serialized 3rd-level grants      | parse → permissions                                                                 | ◐                                    |
| child_sub_sub_master | text | serialized 4th-level grants      | parse → permissions                                                                 | ◐                                    |

> **Required artifact:** a **menu-code → permission-name catalogue** (the legacy menu tree mapped to the new permission vocabulary). This is the single most labour-intensive part of Slice 1 and must be reviewed before load. Menu visibility in the new system is _derived from_ these permissions, not the reverse (B.1#2).

### 7. `externaluser_master` (row-level menu/submenu/button per user per year)

| Legacy column                      | Type                 | Target handling                                                                           | Status                                |
| ---------------------------------- | -------------------- | ----------------------------------------------------------------------------------------- | ------------------------------------- |
| user_id                            | int                  | resolve to users.id                                                                       | ☐                                     |
| menu_id / submenu_id / button_name | varchar/int/varchar  | each (menu,submenu,button) tuple → a permission grant for that external user              | ◐ map button_name → action permission |
| txtYear                            | int (default 201819) | resolve to academic_year_id; decide if external grants are year-scoped or carried forward | ◐ Open-Q (year scoping of perms)      |

### 8. `user_authorisations` (module strings per user per year)

| Legacy column | Type        | Target handling                                | Status                                         |
| ------------- | ----------- | ---------------------------------------------- | ---------------------------------------------- |
| txtUserName   | varchar(11) | resolve to users.id by username                | ☐                                              |
| txtModule     | varchar(25) | module string → coarse module-level permission | ◐ confirm population (F3: likely sparse/empty) |
| txtYear       | int         | academic_year scope                            | ☐                                              |

**Reconciliation acceptance (ties to A.2 Gate 5 / Slice 1 acceptance):** for a sampled set of real users, the union of grants derived from all three schemes must equal the new role/permission set — **no privilege escalation and no silent loss**, proven by test.

## 9. `username_password_student` → student/parent credentials

**Note:** the student/parent _records_ belong to **Slice 2**, but **credential hashing is a Slice 1 security concern** and is recorded here so it isn't missed.

| Legacy column              | Type         | Target handling                                                                       | Status                        |
| -------------------------- | ------------ | ------------------------------------------------------------------------------------- | ----------------------------- | --- |
| student_id                 | varchar(100) | resolve to students.id (Slice 2) — **bridge until Slice 2**                           | ◐ cross-slice                 |
| login_name                 | varchar(100) | credential.username                                                                   | ☐                             |
| password / parent_password | varchar(100) | **plaintext → hash on load (argon2id/bcrypt); force first-login reset** (B.1#1 / S-1) | **security-critical** · ☐     |
| password_change_flag       | int          | credential.must_reset                                                                 | derive: set true on migration | ☐   |
| txtYear                    | varchar(100) | academic_year scope                                                                   | ☐                             |

## 10. `login_details` + `users_logs` → `auth_events`

Both legacy login logs unify into one structured `auth_events` table (replaces U-2 informal logs).

| Legacy source.column                             | → auth_events                  | Transform                                     | Status                   |
| ------------------------------------------------ | ------------------------------ | --------------------------------------------- | ------------------------ |
| login_details.login_user_id / users_logs.user_id | user_id (FK)                   | resolve                                       | ☐                        |
| login_details.login_at / users_logs.login        | occurred_at                    | **varchar→DATETIME** (F6); event_type='login' | ☐                        |
| login_details.logout_at / users_logs.logout      | (paired logout event)          | varchar→DATETIME                              | ☐                        |
| user_ip_address / current_ip                     | ip_address                     | —                                             | ☐                        |
| users_logs.browser / system / current_location   | user_agent / device / location | utf8mb4                                       | ☐                        |
| login_status / flag                              | result                         | map to enum('success','failure','logout')     | ◐ confirm flag semantics |

> **History migration is optional** (Open decision): auth logs may be **archived cold** rather than loaded live, since they are not operationally required. Recommend cold-archive; start `auth_events` fresh at cutover.

## 11. `users_activity` → `audit_logs` (Slice 0 subsystem)

Free-text activity log (~602k rows). **Recommend cold-archive, not live migration** — it is unstructured (`activity_description` free text, `created_at varchar`) and the new structured `audit_logs` (C.3) starts fresh. Record the decision; exclude from live load unless stakeholders require historical audit continuity (Open-Q7).

---

## Slice 1 migration order (within the slice)

1. `boards` (de-dup) → `designations` → `academic_years` → `schools` (resolve board_id).
2. `users` (auth) + `staff_profiles`; carry bcrypt; drop `password_text`; resolve `school_id`.
3. Role derivation (5c) + **permission catalogue** build → assign roles/permissions (6–8).
4. Student/parent credential hashing strategy staged (9) — executes with Slice 2 student load, bridged.
5. `auth_events` start fresh (10); `users_activity`/logs cold-archived (11).

## Open items this dictionary raises (add to Part F.1 register)

- **role_id semantics** (5c) — confirm the residual `role_id`→role lookup.
- **menu-code → permission catalogue** (6) — the big reconciliation artifact; review before load.
- **board authoritative list + CBSE representation** (F2, ties Open-Q3).
- **perm year-scoping** — are external/module grants year-scoped or carried forward? (7–8)
- **history load vs cold-archive** for auth/activity logs (10–11) and PII retention (Open-Q7).
  _End of Slice 1 field-mapping dictionary — planning artifact. Loaders and migrations are produced by Claude Code inside the gates._
