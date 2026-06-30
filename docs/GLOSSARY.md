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

## Students (Slice 2)

The 220-column `student_master` god table normalises into a lean identity plus
focused tables (ADR-010). Identity is single per school; per-year facts move to
`student_enrolments` (B.1#9).

| Legacy | New | Notes |
| --- | --- | --- |
| `student_master` (39,394 per-year rows) | `students` (one identity per school) | D-3 per-year duplication collapsed; 26,097 clean rows → 7,226 students (ADR-010) |
| `numGRNO` (int, school-scoped) | `students.gr_number` + natural key `(school_id, gr_number)` | `txtGRNO` is 99% empty — `numGRNO` is the GR (ADR-010/013) |
| `numStudentID` (15% missing, many-to-many) | `students.legacy_student_id` (trace only) | not the identity key — too dirty (81 multi-name, 3,642 cross-school) |
| `numAutStudentID` (per-row autonumber) | `students.legacy_row_id` (trace) | source-row lineage |
| per-year row (`txtYear` + `numStandard`/`txtDivision`/`numRollNo`) | `student_enrolments` (student × year × std × div × roll) | year is a dimension; `numRollNo` was float (D-4) → integer |
| `numStandard` / `txtDivision` | `student_enrolments.standard_label` / `division_label` | label until Slice 3 masters add FKs |
| `txtFather*` / `txtMother*` / `txtCrech*` | `student_guardians` (relation, name, contact, income) | one-to-many; income is exact DECIMAL (B.1#5) |
| `txtResPhone*` / `txtF/MMobileNo` / `txt*emailID` | `student_contacts` (type, value) | normalised contact points |
| `txtFlatNo`/`txtBldgName`/`txtArea`/`txtCity`/`txtpincode`… | `student_addresses` (type, line1/2, city, …) | one-to-many addresses |
| `bl*Certf` flags + file paths + `student_master_documents` | `student_documents` (document_type, file_path) | ~2.7k legacy doc rows |
| `numWeight`/`numHeight`/`blDisabled`/uniform sizes | `student_medical` (1:1) | medical extension |
| `blBusFacility`/`txtBusStop`/`mode_of_transport`… | `student_transport_assignments` (year-scoped) | fee amounts are Slice 5 |
| `blSchoolLeft` / `dtSchoolLeft` / `txtReason` | `students.status` (enum) / `left_on` / `left_reason` | school-left lifecycle |
| `username_password_student` (plaintext) | `student_credentials` (hash + `must_reset`) | hasher built in Slice 1, load executes in Slice 2 (B.1#1) |
| `student_fields_user_validation` (per-user/year JSON field lists) | `student_field_permissions` (+ `StudentFieldGate`) | field-level edit, a refinement on RBAC (B.1#2) |
| `student` (49-col latin1 table, 1 live row) | — | abandoned decoy; not imported |
| `student_master_30_06_2023` | — | dated backup; excluded |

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
