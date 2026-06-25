# Glossary — legacy → new vocabulary

A map from the legacy eSchoolPlus terms (often Hungarian-notation, `txt`/`num`
prefixed) to the modern names, so anyone reading the code or the migration
loaders understands the lineage. When a loader writes `legacy_*`, it is keeping
the join-back key named here, droppable post-cutover.

## Naming conventions

| Legacy habit | Meaning | New convention |
| --- | --- | --- |
| `txt…` prefix | a varchar column (`txtSchoolName`, `txtYear`) | plain snake_case (`name`, `label`) |
| `num…` prefix | an int column (`numSchoolCode`) | plain snake_case (`legacy_school_code`) |
| `…_master` table | a master/lookup table (`school_master`) | plural noun (`schools`) |
| `_30_06_2023` table suffix | a dated backup table | **prohibited** — version control is history |
| magic int flags | `current_year=1`, `master_admin=1` | booleans / a derived role / a dimension row |

## Identity & organisation

| Legacy | New | Notes |
| --- | --- | --- |
| `numSchoolCode` (int, scattered on 100+ tables) | `schools.id` (FK) via `schools.legacy_school_code` | the tenant key; a CSV of codes = multi-school user (ADR-006) |
| `school_master` (34 per-year rows) | `schools` (7) | per-year duplicates collapsed (ADR-001) |
| `txtYear` (e.g. `201819`) | `academic_years.label` (`2018-19`) + `academic_year_id` FK | year is a dimension, not a stamped string (ADR-001) |
| `current_year = 1` | `academic_years.is_current` (exactly one) / `AcademicYear::current()` | single source of truth |
| `board` (dirty, dup ICSE) | `boards` (de-duped) | examination board |
| `designation_master` | `designations` (`name`, `type`) | teaching / nonteaching |
| `users.fullname` | `users.name` | latin1 → utf8mb4 |
| `users.username` | `users.username` | **the unique credential** (ADR-005) |
| `users.email` (100+ dup placeholders) | `users.email` (nullable) | shared placeholders → NULL (ADR-005) |
| `users.password` (bcrypt) | `users.password` | carried verbatim; Laravel verifies bcrypt |
| `users.password_text` (plaintext) | — | **never migrated** (B.1#1) |
| `users.role_id` (251/252 NULL) | `users.legacy_role_id` (trace only) | dead; never selects a role (ADR-004) |
| `users.master_admin` / `location_admin` | derived → `School Admin` role | no auto Super Admin (ADR-004) |
| `users.user_type` (`staff`/`internal`/`ecomm`) | derived role input | no `external` value exists in `users` |
| `users.staff_*` (HR columns) | `staff_profiles.*` (1:1 split) | lean auth identity vs HR profile |

## Access & permissions

| Legacy | New | Notes |
| --- | --- | --- |
| `backend_menubar` (13) + `backend_menubar_sublink` (133) | `PermissionCatalogue` (193 permissions) | screens → `<area>.<resource>.<action>` |
| `extra_buttons` (Export, Print, Pay Fee…) | permission actions (`export`, `print`, `pay`…) | the fine-grained surface |
| `user_master` (serialized menu blobs) | role → permission grants | mostly orphaned (only `user 4` live) |
| `externaluser_master` (row-level button grants) | external-grant mapping | **deferred to Slice 2** |
| `user_authorisations` (module strings) | coarse module grants | ancient; mostly unresolved, deferred |
| menu visibility controls access (legacy S-7) | access controls menu | permission-derived UI, never the reverse (B.1#2) |

## Students & fees (forward references, Slice 2+)

| Legacy | New | Notes |
| --- | --- | --- |
| `grno` (general register number) | `students.gr_number` (Slice 2) | per-school admission number |
| `username_password_student` (plaintext) | hashed credentials + force reset | hasher built in Slice 1, load gated to Slice 2 |
| `student_master` (per-year duplicate rows) | `students` (one identity) | D-3 per-year duplication collapsed |

## Project / process terms

| Term | Meaning |
| --- | --- |
| **Slice** | one vertical, shippable increment (Slice 0 = platform, Slice 1 = identity/access/org, …) |
| **Five gates** | Architecture · Code · Schema · Security · Acceptance reviews, each blocking (Master Plan A.2) |
| **HALT** | a deliberate stop for human review before an irreversible/ambiguous step (e.g. before the grant load) |
| **Quarantine** | "ambiguity halts" — an unmapped record is flagged for review, never guessed (E.2) |
| **Invariant** | a firm rule that holds across all slices (Master Plan B.1, e.g. "no plaintext credentials") |
| **Blueprint finding** | a numbered legacy defect being eliminated (D-1 missing FKs, D-2 sequences, S-7 menu-as-authz, …) |
| **FU-x** | a follow-up fix tracked across slices (FU-1 = legacy fixture isolation, ADR-007) |
