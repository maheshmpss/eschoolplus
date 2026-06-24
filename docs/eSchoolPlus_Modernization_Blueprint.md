# eSchoolPlus ERP — Modernization & Migration Blueprint

**Prepared for:** Parasight Solutions
**Subject system:** eSchoolPlus — Yii2 SaaS School/College ERP
**Target platform:** Laravel 12+ / Livewire / Alpine.js / Tailwind CSS / MySQL (or PostgreSQL)
**Document type:** Discovery, Analysis, Architecture & Migration Plan (planning only — no implementation)
**Status:** Draft for review and approval

> **Scope note.** This document is a pre-implementation assessment. It contains **no** converted code, **no** Laravel scaffolding, and **no** migrations. Its purpose is to make the subsequent build executable module-by-module with minimal ambiguity.

---

## How this assessment was produced

The findings below are derived from direct static analysis of the two supplied artifacts:

- **Source code** — the Yii2 _advanced_ application (`backend`, `frontend`, `common`, `console` tiers), ~2,958 application PHP files (excluding `vendor`).
- **Database** — a 1.27 GB phpMyAdmin SQL dump (`admin_eschoolplus`, MariaDB 10.11), **166 tables**, schema and index definitions extracted and reviewed; bulk row data was _not_ loaded, but volumes were inferred from `AUTO_INCREMENT` watermarks.
  Where a claim is structural (counts, engines, charsets, columns, credentials), it was measured, not estimated. Where a claim is interpretive (intent, workflow), it is flagged as such.

---

# 1. Executive Summary

eSchoolPlus is a mature, **feature-rich** multi-school ERP that has clearly been in continuous production use for years (academic-year data from `201819` onward, ~67 school codes, ~457 staff users, 3.2M online-test answer rows). Functionally it is **broad and battle-tested**: it covers admissions, the full student lifecycle, attendance, a deep examination/grading/report-card engine, a complete fees-and-finance subsystem, transport, communication, a school store/e-commerce + procurement module, online learning, and a public CMS. This breadth is the system's primary asset and must be preserved.

Technically, however, the codebase exhibits the classic signature of **long-lived, edit-in-production legacy software**. The single most visible problem is **process discipline, not framework choice**: the repository contains ~948 dated backup files (e.g. `Controller_28-01-2026.php`), the controllers folder has vendored third-party libraries committed into it, and the database itself carries dated backup _tables_ (`student_master_30_06_2023`, `category_master_old`). Beneath that, there are **serious, concrete security and data-integrity defects**: plaintext password storage and plaintext-equality login for the student/parent mobile API, hardcoded SMTP/SMS/gateway credentials in source, CSRF and cookie validation globally disabled, the debug toolbar and Gii left enabled in the production config, and an **unauthenticated web-accessible cron endpoint**. At the data layer, referential integrity is effectively unenforced (2 foreign keys across 166 tables), the schema relies on a ~220-column "god table" with Hungarian-notation columns, ~138 tables are `latin1`, and data is **physically duplicated per academic year** via a `txtYear` column on 59 tables.

The recommended path is a **strangler-fig, domain-by-domain rebuild on Laravel 12**, not a line-by-line port. The business logic should be re-expressed against a cleaned, normalized schema with a proper RBAC and audit foundation, while the legacy database remains the source of truth during a controlled data migration. The work decomposes naturally into **17 functional domains** and a proposed **8-slice delivery sequence** that front-loads the foundational platform (identity, org, students) and sequences finance last, behind the data and integration work it depends on.

**Headline risks:** (1) the financial subsystem's receipt-number counters are concurrency-unsafe and must be re-architected before go-live; (2) per-year data duplication makes "one true student record" a non-trivial migration problem; (3) the absence of foreign keys means latent orphaned data that will surface only under a stricter schema.

---

# PHASE 1 — System Discovery (Complete Inventory)

## 1.1 Platform & stack (as-built)

| Layer     | Technology                                                                                                   | Notes                                                 |
| --------- | ------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------- |
| Framework | Yii2 `^2.0.53` (advanced template)                                                                           | `backend`, `frontend`, `common`, `console` tiers      |
| Language  | PHP 8.x (README cites 8.3.6; dump generated under 8.4)                                                       | Originally much older — code shows PHP 5/7-era idioms |
| DB        | MariaDB 10.11 / MySQL                                                                                        | 166 tables, mostly InnoDB, mixed charsets             |
| Front-end | Bootstrap 4/5, jQuery 3.6, Kartik/Krajee widgets, Select2, DataTables, CKEditor 4.22.1, Highcharts, Chart.js | Server-rendered Yii views + heavy jQuery              |
| Reporting | PhpSpreadsheet (Excel), print-this, PDF receipts                                                             |                                                       |
| Mobile    | Native app(s) consuming a monolithic JSON API                                                                | FCM push, plaintext-credential login                  |
| Auth      | Custom (no Yii `authManager`)                                                                                | Flag- and menu-based, see §1.5                        |

## 1.2 Application tiers & module surface

Counts below exclude `vendor` and the ~948 dated backup files.

| Tier           | Canonical controllers | Models | Purpose                                                          |
| -------------- | --------------------- | ------ | ---------------------------------------------------------------- |
| `backend`      | **139**               | ~292   | Staff/admin ERP (the bulk of the system)                         |
| `frontend`     | **46**                | ~128   | Parent/student/teacher portals + mobile API + public CMS         |
| `common`       | —                     | ~32    | Shared models (admissions, user, SMS, school master)             |
| `console`      | **0**                 | 0      | **Empty** — no CLI commands; cron runs over HTTP instead         |
| **Views**      | —                     | —      | **~1,132** view files (UI scale indicator)                       |
| **Migrations** | —                     | —      | **1** (only the default Yii RBAC `init`) — schema was hand-built |

> **Significant:** an empty `console` tier plus a single migration means there is **no schema-as-code history and no proper job runner**. Both are foundational gaps the target architecture must close.

## 1.3 Functional domains (consolidated from controllers + tables)

The ~185 canonical controllers collapse into **17 functional domains**:

1. **Identity, Access & Organisation** — `users`, `user_master`, `externaluser_master`, `user_authorisations`, `login_details`, `username_password_student`, `school_master` (~67 schools), `years_master`, `board`, `designation_master`.
2. **Student Information System (SIS)** — `Student`, `Studentmaster`, `Grno`, `Rollno`, `StudentLeavingCertificate`, `StudentFieldPermission`; tables `student`, `student_master` (~220 cols), `student_master_documents`, `student_photo`.
3. **Admissions** — `Onlineadmissionform`, `Cbseadmissionform`, `Sscadmissionform`, `Preprimaryadmissionform`, `Admissionformenquiry`, form-activation + scrutiny controllers; tables `online_admission_form`, `*_admission_form`, `scrutiny_list_activation`, `*_form_activation`, `online_admission_fees(+_installments)`.
4. **Academic Structure** — `Standard(master)`, `Division(master)`, `Section`, `Courses`, `Subjectmaster`, `Subjectdefinition`, `Subjectcategory`, `Housemaster`.
5. **Attendance** — `Attendance`, `Studentattendancedisplay`, `Staffdailyregister`; tables `student_attendance(_display)`, `staff_daily_register` (~69k rows).
6. **Examinations & Assessment** — `Exammaster`, `Examcode`, `Entryofmarks`, `Internalmarks`, `Entryofdescriptiveremarks`, `Assessmentsheet`, `Gradingsystem`, `Examresultanalysis`, `Studentexamreport`; grading split scholastic/co-scholastic incl. ICSE variants; report-card + result-statement printers.
7. **Online Examination** — `OnlineExam`, `Onlinetest(+random/added questions)`, `Question(category)`; tables `onlinetest*`, `online_exam`, `exam_question`, `student_onlinetest_*` (**~3.26M** answer rows — largest dataset).
8. **Fees & Finance** — `Fees`, `Feelabels`, `Installments`, `Newadmissioninstallments`, `Feespaidinadvance`, `Feesrefund(+bus/invoicing)`, `Fine`, `Missedpayments`, `Outstandingfee`, `Otherfeemaster/receipt`, `Postdatedcheques(+bus)`, `Receipt`, `Printreceipts`, `Exporttotally`; receipt-counter tables `GenRecpNo`/`GenBusRecpNo`/`gen*recpno`.
9. **Transport** — `Busstop(assign)`, `Busfees`, `Busreceipt`, `Outstandingbusfee`, `Printbusreceipts/statement`; tables `bus`, `bus_shift`, `bus_stops`, `student_bus_route`, `mode_of_transport`.
10. **Communication & Notifications** — `Communication`, `Announcements`, `Sms(manager)`, `Homework` (FCM push), `Messagedesk`; tables `communication`, `announcement`, `smsmanager`, `notification_read`, `conversations`.
11. **Library** — `Books`; tables `books`, `library_subject_master`, `elibrary_pdf_files`.
12. **Inventory / Store / E-commerce / Procurement** — `Products`, `Productcategory`, `Itemmaster/group`, `Itemmanagement`, `Inventory`, `Stockmaster`, `Purchase(order)`, `Vendor`, `Ecommusers`, `Ecommreport`; tables `products`, `cart`, `orders`, `order_fulfillment`, `purchase_orders`, `vendors`, `stock_activity` (~110k rows).
13. **Online Learning** — `Videolectures`, `Videogallery`, `Zoomsessions` (Zoom integration); tables `videolectures`, `video_gallery`, `zoomsessions` (~1,805 rows).
14. **Public CMS / Marketing** — `Aboutus`, `Contactus`, `Career`, `Feedback`, `Gallery`, `Cms`, `Guidelines`, `Privacypolicy`; tables `career`, `events(_images)`, `event_feedback`, `sliderimages`, `feedback_questions`.
15. **Reporting & Analytics** — `Consolidatedreport`, `Strengthanalysis`, `Threesixtyreport`, `Threesixtyfeereport`, `Classreport`, `Viewreport(divisionwise/standardwise)`, `Idcardprinting`, `Useridcardprinting`.
16. **Reference / Master Data** — `Caste(category/master)`, `Religion(master)`, `Bloodgroup`, `Bankmaster`, `Categorymaster`, `Designation`, `Agecriteriamaster`, `Holidayslist`, `Activity`, GST.
17. **System / Ops** — `Cronjob` (HTTP cron), `Transferdata` (year rollover), `Language`, `Mobileappmenubar`, `Backendmenubar`, `auto_backup`, `geo_locations`.

## 1.4 Integrations & external dependencies (confirmed in source)

| Integration     | Mechanism                                                                                             | Evidence / risk                                                                                                        |
| --------------- | ----------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| **Email/SMTP**  | PHPMailer (vendored, old)                                                                             | Hardcoded host/user/**password** in `CronjobController` (`gpps@gurukulintl.com` / cleartext); hardcoded BCC recipients |
| **SMS**         | HTTP gateway `sendsms.sandeshwala.com`                                                                | **Credentials in the URL query string** in cleartext (`username=…&password=123456`)                                    |
| **Payments**    | CCAvenue + PayU                                                                                       | `Apppayment`/`Fees` controllers, `paysandbox.php` views, `payment_info`/`payment_mode`                                 |
| **Push**        | Firebase Cloud Messaging (FCM)                                                                        | Triggered from `Homework`, `Announcements`, `Communication`; failures logged to `fcm404.log`                           |
| **Zoom**        | Zoom API                                                                                              | `Zoomsessions` (live classes)                                                                                          |
| **Google APIs** | `google-api-php-client` **(two full copies, PHP7.0 & PHP7.4)** committed under `backend/controllers/` | Major repo bloat + outdated transitive deps                                                                            |
| **Tally**       | XML/Excel export                                                                                      | `Exporttotally`, `Tallyfeeheads` — accounting hand-off                                                                 |

## 1.5 Users, roles & permissions (as-built)

There is **no Yii RBAC `authManager`**. Authorization is a hybrid of **three overlapping mechanisms**:

- **Coarse flags** on `users`: `master_admin`, `location_admin`, `role_id`, `user_type` (`internal`/external).
- **Serialized menu blobs** in `user_master` (`menu_master`, `submenu_master`, `sub_sub_master`, `child_sub_sub_master` as TEXT) — i.e. permissions are _menu visibility_, stored as serialized text.
- **Row-level grants** in `externaluser_master` (menu/submenu/button per user per year) and `user_authorisations` (module string per user per year).
  Enforcement is **inconsistent**: of 139 backend controllers, only **41** declare `AccessControl` behaviors and **10** declare no `behaviors()` at all. Effective roles in practice: **Master/Super Admin, Location (school) Admin, Internal Staff/Teacher, External User, Student, Parent** (the last two via the portal/mobile API).

## 1.6 Scheduled jobs, notifications, reports, exports

- **Scheduled jobs:** `CronjobController::actionDailyfeecollection` (and siblings) — **HTTP-triggered**, run via external cron hitting a URL, **no authentication**, emailing daily collection summaries.
- **Notifications:** SMS (admissions, fees, enquiries), Email (cron summaries, password resets), FCM push (homework, announcements, communication).
- **Reports:** consolidated, strength analysis, 360°, fee 360°, class/division/standard-wise, exam result analysis, attendance, student/staff registers.
- **Exports:** PhpSpreadsheet (Excel) across ~7 modules, PDF receipts/report-cards/statements, ID-card printing (student + user), Tally export.

---

# PHASE 2 — Business Process Mapping

Each domain is reverse-engineered below into _purpose, inputs, outputs, dependencies, roles, rules, states_. Workflow states marked **(inferred)** are reconstructed from table/controller names and activation/scrutiny patterns, and are flagged as **open questions** in Phase 8 for stakeholder confirmation.

## 2.1 Admissions (online → scrutiny → activation → enrolment)

- **Purpose:** capture prospective-student applications (general, CBSE, SSC, pre-primary), screen them, and convert approved applicants into enrolled students.
- **Inputs:** public/online application forms, uploaded documents (`online_admission_form_documents`), admission form fee.
- **Outputs:** scrutinised shortlist, activated forms, enrolment into `student`/`student_master`, GR number allocation, admission receipt.
- **Dependencies:** Academic Structure (standard/division), Fees (form fee + admission installments), SMS/Email notifications, GR-number generator.
- **Roles:** Applicant/Parent (submit), Admission Clerk/Admin (scrutinise), Location/Master Admin (activate).
- **Workflow states (inferred):** `Draft → Submitted → Under Scrutiny → Approved/Activated → Enrolled` (with `Rejected` branch). `scrutiny_list_activation` and `*_form_activation` gate visibility of each stage.
- **Business rules (inferred):** form availability is per-board and per-window (activation tables); fee must be paid before final submission for some boards; age criteria validated via `age_criteria_master`.

## 2.2 Student Information Lifecycle

- **Purpose:** maintain the authoritative student record across the academic lifecycle and year rollovers.
- **Inputs:** enrolment data, parent/guardian details, category/caste/religion, transport need, documents, photo.
- **Outputs:** student master record (per year), GR register, roll-number lists, leaving certificate, ID cards.
- **Dependencies:** Admissions (source), Academic Structure (class/division/roll), Transport (bus need), Fees (fee card linkage via `numFeeCrdNo`).
- **Roles:** Admin/Clerk (CRUD), Teacher (read + limited), Parent/Student (read via portal).
- **Workflow states:** `Active → School-Left` (`blSchoolLeft`/`dtSchoolLeft`), per-year snapshot rows.
- **Rules:** field-level edit permissions controlled by `StudentFieldPermission`; promotion creates a **new per-year row** (see Phase 4 — data duplication).

## 2.3 Academic Structure & Subject Definition

- **Purpose:** model standards, divisions/sections, subjects and how subjects are assigned per class/teacher.
- **Inputs:** class/section masters, subject masters, subject definitions, staff–subject assignments (`staff_std_subject`).
- **Outputs:** the academic scaffold every other academic module references (timetables, marks, attendance, report cards).
- **Dependencies:** drives Attendance, Examinations, Online Exams, Timetable.
- **Roles:** Admin/Academic Coordinator.
- **Rules:** subjects are defined per board/standard/year; grading scheme (scholastic vs co-scholastic, ICSE variants) is selected at this layer.

## 2.4 Attendance

- **Purpose:** record daily student attendance and staff daily register.
- **Inputs:** class rosters, date, period/shift.
- **Outputs:** attendance display, attendance reports, inputs to report cards and parent app.
- **Dependencies:** Academic Structure, SIS, Notifications (absence SMS — inferred).
- **Roles:** Teacher (mark), Admin (report), Parent (view).
- **Rules:** holidays (`holidays_list`) excluded; per-year scoping via `txtYear`.

## 2.5 Examinations, Assessment & Report Cards

- **Purpose:** the system's most complex domain — define exams, capture marks (internal + term), apply grading schemes, generate report cards and result statements, and analyse results.
- **Inputs:** exam masters, exam timetables, subject definitions, marks entry (`entryofmarks`, `internalmarks`), descriptive remarks, grading config.
- **Outputs:** computed grades, report cards (multiple board templates), result statements, consolidated/360° analysis.
- **Dependencies:** Academic Structure (subjects/standards), SIS (students), Grading config.
- **Roles:** Teacher (marks entry, remarks), Exam Coordinator/Admin (config, lock, publish), Parent/Student (view results).
- **Workflow states (inferred):** `Exam defined → Marks entry open → Marks entry locked → Results computed → Report card published`.
- **Rules:** grade boundaries from `grade_master`/`grade_scholastic(_icse)`/`grade_coscholastic(_icse)`; co-scholastic graded separately; report-card template selected by board.

## 2.6 Online Examination

- **Purpose:** deliver MCQ/online tests and auto-grade them at scale.
- **Inputs:** question bank (`exam_question`, categories, random/added sets), test configuration, student attempts.
- **Outputs:** per-student answers (`student_onlinetest_question_answers_result`, ~3.26M rows), subject-wise results.
- **Dependencies:** SIS, Academic Structure; high-write-volume — the dominant data growth area.
- **Roles:** Teacher (author), Student (attempt), System (auto-grade).

## 2.7 Fees & Finance (highest-risk domain)

- **Purpose:** define fee structures, generate installments, collect payments (cash/cheque/PDC/online), issue numbered receipts, handle fines, refunds, advances, outstanding tracking, and export to Tally.
- **Inputs:** fee labels/heads, student fee cards, payment events, gateway callbacks (CCAvenue/PayU), cheque/PDC details.
- **Outputs:** **sequentially numbered receipts** (`GenRecpNo` counters), installment schedules, outstanding/missed-payment reports, refunds, advance adjustments, Tally export, daily collection email.
- **Dependencies:** SIS, Transport (bus fees), Payment gateways, Tally, Cron.
- **Roles:** Cashier/Accounts (collect, refund), Admin (configure), Parent (pay online).
- **Workflow states (inferred):** `Fee assigned → Installment due → Paid/Part-paid/Overdue → Receipt issued`; for PDC: `Recorded → Presented → Cleared/Dishonoured` (`ChqDishonouredCharges`).
- **Critical rule/risk:** receipt numbers are generated by **read-increment-write on a counter row** (`GenRecpNo.numRecpNo` per section/year/school) — concurrency-unsafe (see Phase 3 & 4).

## 2.8 Transport

- **Purpose:** manage routes/stops/shifts, assign students, bill bus fees, issue bus receipts, track outstanding bus fees and refunds.
- **Inputs:** routes, stops, shifts, student assignment, bus-fee structure.
- **Outputs:** bus receipts (own counter `GenBusRecpNo`), bus statements, outstanding bus-fee reports, bus-fee refunds.
- **Dependencies:** SIS, Fees.
- **Roles:** Transport In-charge, Accounts, Parent.

## 2.9 Communication & Notifications

- **Purpose:** broadcast announcements, homework, and messages to parents/students via in-app, SMS, email, and FCM push; track read state.
- **Inputs:** message content, target audience (class/division/student), channel selection.
- **Outputs:** delivered notifications, `notification_read` tracking, homework records, message-desk threads (`conversations`).
- **Dependencies:** SMS/Email/FCM integrations, SIS audience selection.
- **Roles:** Teacher/Admin (send), Parent/Student (receive).

## 2.10 Inventory / Store / E-commerce / Procurement

- **Purpose:** run a school store/bookshop (catalogue, cart, orders, fulfilment) **and** procurement (purchase orders, vendors, stock, inventory movements).
- **Inputs:** products/kits, categories, vendor data, purchase orders, stock activity.
- **Outputs:** customer orders + fulfilment, stock ledger (`stock_activity`, ~110k rows), purchase orders, e-commerce reports.
- **Dependencies:** Identity (e-comm users), Fees/Payments (store payments — inferred), Inventory counters (`gen_inventory_recp_no`).
- **Roles:** Store Manager, Purchaser, Parent/Customer.

## 2.11 Online Learning, Library, CMS (supporting domains)

- **Online Learning:** video lectures, video gallery, Zoom live sessions; roles Teacher (publish) / Student (consume).
- **Library:** book catalogue, subject mapping, e-library PDFs.
- **CMS/Public:** careers, events + feedback, sliders, about/contact, privacy/guidelines — public marketing surface, low coupling.

## 2.12 Cross-cutting: Year Rollover (`Transferdata`)

A first-class business process: at academic-year change, master/definition/assignment data is **copied forward** into new `txtYear`-stamped rows (`Transferdata`, `Transfersubjectdefinition`). This is the mechanism that produces per-year data duplication and is central to the data-migration design (Phase 7).

---

# PHASE 3 — Current System Audit (Findings only, no remediation code)

Findings are categorised **Critical / High / Medium / Low** by exploitability and blast radius. Each is grounded in observed evidence.

## 3.1 Security

| #    | Sev          | Finding                                                                                                                                                                                                                             | Evidence                                                                                                                                  |
| ---- | ------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- | ---- |
| S-1  | **Critical** | **Plaintext student/parent passwords** stored and matched by SQL equality on the mobile API login. No hashing, no token issuance.                                                                                                   | `ApiController` login: `andWhere(['password' => $post_data['password']])`; `username_password_student.password`/`parent_password` columns |
| S-2  | **Critical** | **Plaintext password column** (`password_text`) alongside the bcrypt `password` on the `users` (staff) table.                                                                                                                       | `users` schema                                                                                                                            |
| S-3  | **Critical** | **CSRF validation globally disabled** (and cookie validation off) in `common` and `backend` configs.                                                                                                                                | `enableCsrfValidation => false` ("CSRF OFF because PHP 8 breaks the old handler")                                                         |
| S-4  | **Critical** | **Unauthenticated, HTTP-accessible cron** endpoints (e.g. daily fee collection) — only a `VerbFilter`, no `AccessControl`. Anyone hitting the URL can trigger mailing/processing.                                                   | `CronjobController::behaviors()`                                                                                                          |
| S-5  | **Critical** | **Hardcoded secrets in source:** SMTP password, SMS gateway username/password (in URL), `cookieValidationKey`.                                                                                                                      | `CronjobController` SMTP block; `SmsController` gateway URLs; `backend/config/main-local.php`                                             |
| S-6  | **High**     | **Debug toolbar + Gii enabled** in the production-bound local config (full stack traces, DB browser, code generator exposed).                                                                                                       | `main-local.php` bootstraps `debug` + `gii`                                                                                               |
| S-7  | **High**     | **Inconsistent authorization:** only 41/139 backend controllers use `AccessControl`; 10 have no `behaviors()`. Authorization is menu-visibility, not enforced policy — endpoints may be reachable by direct URL regardless of menu. | controller scan                                                                                                                           |
| S-8  | **High**     | **Raw SQL string construction** present (`createCommand`, dynamic queries) across ≥33 app files — SQL-injection surface where inputs are concatenated.                                                                              | grep of `createCommand`/`queryAll`                                                                                                        |
| S-9  | **High**     | **Default/empty DB credentials** in a committed config (`root` / empty password, `dbname=gurukul`).                                                                                                                                 | `frontend/config/main1.php`                                                                                                               |
| S-10 | **Medium**   | **Vendored Google API client (×2) inside `controllers/`** — outdated transitive libraries shipped in the web-reachable tree.                                                                                                        | `backend/controllers/google-api-php-client--PHP7.0                                                                                        | 7.4` |
| S-11 | **Medium**   | No evidence of rate-limiting, account lockout, or audit of failed logins on the API.                                                                                                                                                | API login flow                                                                                                                            |

## 3.2 Architecture & Maintainability

| #   | Sev          | Finding                                                                                                                                                                                | Evidence         |
| --- | ------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------- |
| A-1 | **Critical** | **~948 dated backup files** committed (`*_28-01-2026.php`, `*_old`, `*_new`, `*_BACKUP`). Source control is being used as a manual versioning scheme; the canonical file is ambiguous. | repo scan        |
| A-2 | **High**     | **God controllers:** `frontend/ApiController` is **3,890 lines / 54 actions**; many controllers mix data access, business logic, presentation, and integration in one class.           | line counts      |
| A-3 | **High**     | **No service/domain layer** — business rules live in controllers and fat models; logic is duplicated across the backup forks.                                                          | structural       |
| A-4 | **High**     | **No CLI/job tier** (`console` empty) and **no migrations** (1 file) — no schema-as-code, no repeatable environment provisioning.                                                      | tiers/migrations |
| A-5 | **Medium**   | **Vendored/forked libraries** (PHPMailer, Google client, CKEditor pinned to last-free 4.22.1) committed in-tree, complicating upgrades and security patching.                          | repo             |
| A-6 | **Medium**   | **Configuration drift:** multiple `.htaccess` snapshots, multiple `main*.php`, env-specific hardcoding of absolute production URLs.                                                    | config files     |

## 3.3 Data Consistency & Integrity

| #   | Sev          | Finding                                                                                                                                                                                                                  | Evidence                          |
| --- | ------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------- |
| D-1 | **Critical** | **Referential integrity essentially absent** — **2 foreign keys across 166 tables.** All relationships enforced (or not) in app code → high risk of orphaned/dangling records.                                           | `schema_alter.sql`                |
| D-2 | **Critical** | **Concurrency-unsafe receipt numbering** — financial receipt numbers come from read-increment-write on counter rows (`GenRecpNo`, `GenBusRecpNo`, etc.). Under concurrent collection this can duplicate or skip numbers. | counter table schemas + Fees flow |
| D-3 | **High**     | **Per-year physical data duplication** — `txtYear` on **59 tables**; students/definitions re-materialised each year. No single canonical student identity across years.                                                  | schema scan                       |
| D-4 | **High**     | **Dates stored as `varchar`** in multiple tables (e.g. `activity_date varchar(100)`, `users_activity.created_at varchar(200)`, login times as strings) — unsortable/uncomparable at DB level, locale-fragile.            | schema                            |
| D-5 | **Medium**   | **Backup tables in the live DB** (`student_master_30_06_2023`, `category_master_old`, `RegFeeRecp_old`, `pre_primary_admission_form_19-10-2022`).                                                                        | table list                        |
| D-6 | **Medium**   | **3 tables with no primary key** (`admission_form`, `fees_memo`, `outstanding_data`).                                                                                                                                    | PK scan                           |

## 3.4 Performance & Scalability

| #   | Sev        | Finding                                                                                                                                                                                                                                           | Evidence                      |
| --- | ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------- |
| P-1 | **High**   | **Under-indexing for the dominant access pattern.** Only ~112 secondary indexes across 166 tables, yet nearly every query filters by `txtYear` + `numSchoolCode` (+ `numStandard`/`txtDivision`). Composite indexes on these are largely missing. | index vs query-shape analysis |
| P-2 | **High**   | **3.26M-row online-test answer table** and 600k-row activity log without an archival/partitioning strategy.                                                                                                                                       | AUTO_INCREMENT watermarks     |
| P-3 | **Medium** | **`latin1` charset on 138 tables** — Unicode (regional language names, emoji, ₹) stored lossily or via mojibake; conversion needed and non-trivial.                                                                                               | charset scan                  |
| P-4 | **Medium** | **MyISAM on 12 tables** — no transactions/row-locking; risky for any table touched by financial or concurrent writes.                                                                                                                             | engine scan                   |
| P-5 | **Medium** | **Synchronous heavy work in request path** (SMS/email/FCM/PDF/Excel generated inline) — no queue; slow requests and failure coupling (homework save fails if FCM fails).                                                                          | controllers + `fcm404` log    |

## 3.5 UX & Auditability

| #   | Sev    | Finding                                                                                                                                                                                         |
| --- | ------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| U-1 | Medium | jQuery/Bootstrap server-rendered UI with heavy per-page widgets; inconsistent across the ~1,132 views; no design system.                                                                        |
| U-2 | Medium | **Audit trail is informal** — `users_activity` is a free-text description log; `users_logs` captures login/IP as strings. No structured, queryable, tamper-evident audit of _who changed what_. |
| U-3 | Low    | No soft-delete/versioning on master data (deletes are destructive; backup-table habit is the compensating control).                                                                             |

### Severity roll-up

- **Critical:** S-1, S-2, S-3, S-4, S-5, A-1, D-1, D-2 (8)
- **High:** S-6, S-7, S-8, S-9, A-2, A-3, A-4, D-3, D-4, P-1, P-2 (11)
- **Medium/Low:** the remainder.
    > The Critical cluster is dominated by **finance integrity (D-2), data integrity (D-1), and credential handling (S-1/S-2/S-5)**. These define the non-negotiable acceptance criteria for the target build.

---

# PHASE 4 — Database Assessment

## 4.1 Current shape (measured)

- **166 tables**, MariaDB 10.11. Engines: **154 InnoDB / 12 MyISAM**. Charsets: **138 latin1 / 13 utf8mb3 / 15 utf8mb4**.
- **Foreign keys: 2.** Secondary indexes: ~112. Primary keys: 163/166.
- **Naming:** Hungarian notation (`txt*`, `num*`, `dt*`, `bl*`) mixed with snake_case in newer tables — two generations of conventions coexisting.
- **Core entity bloat:** `student_master` ≈ **220 columns** (a separate `student` table has 51) — overlapping, partially redundant representations of the same concept.
- **Year partitioning by column:** `txtYear` on **59 tables** is the de-facto sharding key alongside `numSchoolCode` (multi-tenant by column; ~67 school codes in one DB).

## 4.2 Entity-relationship reality

Because FKs are absent, relationships are **implicit** (join-by-convention on `numStudentID`, `numSchoolCode`, `txtYear`, `numStandard`, `txtDivision`, `subject_definition_id`, etc.). The logical core graph:

```
school_master (≈67) ──< users / student_master / fees / exams / everything (numSchoolCode)
years_master ──< (txtYear stamps ~59 tables)
student_master ──< student_attendance, student_marks, student_internal_marks,
                   RegFeeRecp (fees), student_bus_route, student_onlinetest_*,
                   student_master_documents, username_password_student
standard_master / division / section ──< student_master, subject_definition, timetables
subject_master ──< subject_definition ──< staff_std_subject, marks, report cards
exam_master ──< marks / report-card pipeline
GenRecpNo (counter) ──> RegFeeRecp.numRecpNo (per section/year/school)
```

## 4.3 Schema defects (catalogue)

1. **No declared referential integrity** (D-1) → orphan risk on delete; impossible to trust joins without app context.
2. **Counter-table receipt numbering** (D-2) → race conditions on financial sequences.
3. **Per-year row duplication** (D-3) → no stable student identity; reporting across years requires `txtYear` gymnastics; storage growth.
4. **String-typed dates/numbers** (D-4) → `varchar` dates, `numRollNo float`, mixed types; sorting/validation pushed to app.
5. **God table** `student_master` → wide nullable rows, poor cache locality, fragile forms.
6. **Backup tables in production** (D-5) and **PK-less tables** (D-6).
7. **Charset fragmentation** (P-3) → Unicode correctness depends on conversion + reconciliation.
8. **Inconsistent naming** → high cognitive load, error-prone ORM mapping.
9. **Under-indexing** for `(numSchoolCode, txtYear, …)` access pattern (P-1).

## 4.4 Future-state database recommendation (design intent — no migrations here)

**Principles:** normalize the core, make tenancy + academic-year explicit _dimensions_ rather than copied data, enforce integrity at the DB, and standardize types/charset/naming.

1. **Engine/charset:** InnoDB everywhere; `utf8mb4` / `utf8mb4_0900_ai_ci` (or `unicode_ci`) universally. Plan a charset conversion + mojibake-repair pass for legacy `latin1`.
2. **Tenancy:** keep **single-DB multi-tenant** keyed by a real `schools` table with `school_id` FK on tenant-scoped tables. Evaluate (Phase 6) row-level scoping via global query constraints vs. schema-per-tenant — single-DB recommended for ≤ low-hundreds of schools.
3. **Academic year as a dimension:** introduce `academic_years` and model year-scoped facts with an `academic_year_id` FK **instead of duplicating master rows**. A single canonical `students` identity, with **per-year enrolment** rows (`student_enrolments`: student × year × class × division × roll) — this collapses D-3.
4. **Normalize the student god table:** split `students` (identity/demographics) from `student_guardians`, `student_contacts`, `student_addresses`, `student_documents`, `student_transport`, `student_medical`. One-to-one extension tables only where justified.
5. **Receipt sequences (fixes D-2):** replace counter rows with a dedicated, transaction-safe sequence strategy (atomic allocation under a row lock / dedicated sequence table updated inside the payment transaction, or DB sequence in PostgreSQL). Numbering becomes a single committed step with uniqueness constraints `(school_id, academic_year_id, series, number)`.
6. **Referential integrity:** add FKs across the core graph after a **data-cleansing pass** that quarantines orphans (the migration must surface these — they will exist).
7. **Types:** real `DATE`/`DATETIME`/`DECIMAL` for money (never float for currency), `unsignedBigInteger` keys, enums/lookup tables for status fields.
8. **Indexing:** composite indexes on `(school_id, academic_year_id, …)` for hot filters; covering indexes for report queries; partition or archive `student_onlinetest_*` and activity logs.
9. **Naming:** snake_case, singular-model/plural-table Laravel conventions; a documented mapping table (legacy column → new column) becomes a migration artifact.
10. **Auditability:** structured audit (see Phase 6) replacing the free-text `users_activity`.
    > A **legacy→target field-mapping dictionary** (per table) is a required deliverable of Slice 0 before any table is migrated. It is data, not code, and does not violate the "no migrations yet" constraint.

---

# PHASE 5 — Gap Analysis (vs. a modern School ERP)

Existing coverage is strong. Gaps below are what a contemporary, compliant, automation-friendly School ERP would add. Prioritised **P1 (do during rebuild) / P2 (fast-follow) / P3 (roadmap)**.

| Area                      | Gap                                                                                                                                      | Priority      |
| ------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- | ------------- |
| **Security/Identity**     | Hashed credentials everywhere, token-based API auth (Sanctum), MFA for admins, password policies, account lockout                        | **P1**        |
| **Auditability**          | Structured, queryable, immutable audit log (who/what/when/old→new); compliance-grade                                                     | **P1**        |
| **Data integrity**        | DB-enforced FKs, transactional financial ops, idempotent payment callbacks                                                               | **P1**        |
| **RBAC**                  | Unified role/permission model (replace 3 overlapping schemes) with granular, year-aware policies                                         | **P1**        |
| **Background processing** | Real queue/worker + scheduler (replace HTTP cron) for SMS/email/FCM/PDF/exports                                                          | **P1**        |
| **Reporting**             | Self-service/parameterised reporting, scheduled report delivery, dashboards with drill-down                                              | P2            |
| **Compliance**            | Data-privacy controls (consent, retention, right-to-erasure), PII minimisation, India DPDP-style readiness                               | P2            |
| **Communication**         | Unified notification service (multi-channel templates, delivery status, opt-out), WhatsApp channel                                       | P2            |
| **Payments**              | Gateway-agnostic abstraction, reconciliation reports, auto-receipt on callback, refund workflow with approvals                           | P2            |
| **Attendance**            | Biometric/RFID ingestion, period-wise + subject-wise, automated absence alerts                                                           | P2            |
| **Academics**             | Timetable generation/conflict detection, LMS depth (assignments/submissions/grading), CCE/CBSE/state-board report-card templating engine | P2/P3         |
| **Mobile**                | Versioned REST/JSON API contract, push-notification centre, offline-tolerant flows                                                       | P2            |
| **Analytics**             | Early-warning (at-risk students), fee-collection forecasting, cohort analytics                                                           | P3            |
| **Integrations**          | Govt. portals (UDISE+/board APIs), accounting (beyond Tally export), SSO (Google Workspace for Education)                                | P3            |
| **Ops**                   | Automated backups/restore drills, observability (logs/metrics/traces), CI/CD, staging parity                                             | P1 (platform) |

---

# PHASE 6 — Target Architecture

**Stack:** Laravel 12+, Livewire 3 + Alpine.js, Tailwind CSS, MySQL 8 (or PostgreSQL 16). API via Laravel Sanctum. Queue via Redis/database driver + Horizon (if Redis). Scheduler via Laravel's `schedule` + a single system cron entry.

## 6.1 Architectural style & module boundaries

**Modular monolith** (recommended over microservices at this scale): one deployable, internally partitioned into **domain modules** with explicit boundaries. Each of the 17 functional domains becomes a module with its own models, services, policies, Livewire components, and tests. Cross-module calls go through **service interfaces / domain events**, not direct model reach-through.

**Why modular monolith:** matches team size and operational maturity, avoids distributed-systems overhead, yet enforces boundaries that make a later service extraction (e.g. Online Exam, Notifications) possible.

## 6.2 Proposed structure (intent, not scaffolding)

```
app/
  Domain/
    Identity/        (auth, users, roles, permissions, tenancy)
    Organization/    (schools, academic years, boards, designations)
    Students/        (student identity, enrolment, documents, transport link)
    Admissions/      (forms, scrutiny, activation, conversion)
    Academics/       (standards, divisions, subjects, definitions, timetable)
    Attendance/
    Examinations/    (exams, marks, grading, report cards, result analysis)
    OnlineExam/
    Fees/            (structures, installments, receipts, refunds, fines, PDC)
    Transport/
    Communication/   (announcements, homework, messaging, notifications)
    Library/
    Inventory/       (store, orders, procurement, stock)
    Learning/        (video, zoom)
    Cms/
    Reporting/
    Shared/          (audit, sequences, money, notifications dispatcher)
  Support/           (cross-cutting infra: queue jobs, integrations)
```

Each `Domain/<X>/` holds `Models`, `Services`, `Actions`, `Policies`, `Livewire`, `DTO`, `Events`, `Listeners`. Integrations (CCAvenue, PayU, SMS, FCM, Zoom, Tally) live behind **interface-driven adapters** in `Support/Integrations` so providers are swappable and credentials come from config/`.env`/secrets — never source.

## 6.3 Security model

- **Credentials:** bcrypt/argon2 hashing for _all_ identities (staff, student, parent). Eliminate `password_text` and plaintext API login.
- **API auth:** Sanctum tokens; per-device tokens for the mobile app; token expiry/refresh; rate limiting + lockout.
- **CSRF/session:** Laravel CSRF on by default; `SameSite=lax` HTTP-only session cookies; HTTPS-only.
- **Secrets:** `.env` + a secrets store; nothing hardcoded; rotate the leaked SMTP/SMS/cookie keys on cutover.
- **Transport security:** all third-party calls over TLS; SMS gateway moved to POST/HTTPS with credentials out of the URL.

## 6.4 Permission model (unifies the 3 legacy schemes)

A single **RBAC** layer: `roles`, `permissions`, `role_permission`, `model_has_roles` (Spatie-style or equivalent), with **policy classes per domain** enforcing access _server-side on every action_ (closing S-7). Roles seeded from observed reality: Super Admin, School (Location) Admin, Accounts/Cashier, Academic Coordinator, Teacher, Admission Clerk, Store Manager, Parent, Student. Permissions are **scoped by `school_id` and (where relevant) `academic_year_id`**. Menu visibility is _derived from_ permissions, not the source of truth.

## 6.5 API strategy

Versioned (`/api/v1`) REST/JSON contract, documented (OpenAPI), Sanctum-authed, resource-transformer outputs (API Resources), consistent error envelope, pagination, and rate limits. The 54-action god API is decomposed into resource controllers per domain. A compatibility shim can mirror the legacy response shapes during mobile-app transition (see Phase 7 risk).

## 6.6 Audit strategy

Structured, append-only audit: every create/update/delete on auditable models records actor, school, academic year, entity, action, and a **diff (old→new)**. Stored in a dedicated `audit_logs` table (or an audit package), queryable and exportable for compliance. Authentication events (login/logout/failure/IP/device) are separate and structured (replacing `users_logs`).

## 6.7 Logging & observability

Centralised structured logging (JSON), log levels per channel, error tracking (e.g. Sentry), request/queue metrics, and a health endpoint. Replace the ad-hoc `404.log`/`fcm404.log` files.

## 6.8 Background job strategy

All slow/external work (SMS, email, FCM, PDF/Excel generation, Tally export, payment-callback processing, year rollover) becomes **queued jobs** with retries, backoff, and dead-letter handling, supervised by Horizon (Redis) or the DB driver + a supervised worker. Scheduling via Laravel scheduler behind **one** authenticated system cron entry — eliminating the public cron endpoint (S-4).

## 6.9 Money & sequence integrity

A dedicated `Shared/Sequences` service issues receipt/voucher numbers **inside the payment DB transaction** with row-level locking and unique constraints, guaranteeing no duplicate/skipped numbers (fixes D-2). All monetary values use integer minor units or `DECIMAL`, never float.

---

# PHASE 7 — Migration Strategy

## 7.1 Overall approach: Strangler-Fig, domain-by-domain

Rebuild on Laravel behind a stable URL/façade, cutting over **one domain at a time** while the legacy app continues serving the rest. The legacy MariaDB remains the source of truth until each domain's data is migrated and verified; a **read bridge** lets new modules read legacy data where a dependency hasn't been migrated yet. This avoids a big-bang cutover of a live, fee-collecting system.

**Rejected alternative:** automated line-by-line Yii→Laravel conversion — it would faithfully reproduce the Critical defects (plaintext auth, counter races, no FKs) and the 948-file mess. The value is in the rebuild, not the translation.

## 7.2 Dependency graph (build order is derived from this)

```
Identity/Org  ─┬─> Students ─┬─> Admissions
               │             ├─> Academics ─┬─> Attendance
               │             │              ├─> Examinations ─> Report Cards/Reporting
               │             │              └─> Online Exam
               │             └─> Fees ──> Transport(fees) ──> Tally export
               ├─> Communication/Notifications (cross-cutting, needs Students audience)
               ├─> Inventory/Store/Procurement (semi-independent)
               ├─> Learning (Video/Zoom)  } low coupling
               └─> CMS/Public             } low coupling
Shared (Audit, Sequences, Money, Notification dispatcher, Queue) underpins everything.
```

Foundational truth: **nothing meaningful can be built before Identity/Org + the Shared platform**, and **Fees depends on Students + Academics + Sequences + Payments** — which is why finance is sequenced late.

## 7.3 Data migration strategy

1. **Profile & cleanse first.** Build a data-quality report: orphans (no parent record), duplicate students across years, mojibake from `latin1`, string-date parse failures, PK-less tables, backup tables to exclude.
2. **Field-mapping dictionary** per legacy table (Slice 0 deliverable).
3. **Identity collapse.** Resolve per-year duplicated `student_master` rows into one canonical `students` + many `student_enrolments`. Define the matching key (likely `numStudentID`/GR + school) and a conflict-resolution policy — **a key open question** for stakeholders.
4. **ETL in idempotent, re-runnable batches** (extract from legacy → transform/clean → load into target), per domain, with row-count + checksum reconciliation and a quarantine table for rejects.
5. **Charset normalisation** with mojibake repair, validated against a sample of regional-language names.
6. **Money/date re-typing** during transform (varchar→DATE, float/parsed→DECIMAL minor units).
7. **Dual-run verification** for finance: re-derive outstanding/collection figures in the new schema and reconcile to legacy reports before cutover.
8. **Cutover per domain** at an academic boundary where possible (lowest write activity).

## 7.4 Rollback strategy

- **Per-slice rollback:** each migrated domain is feature-flagged; if verification fails, route the domain back to legacy (the read bridge keeps legacy authoritative until sign-off).
- **Immutable legacy snapshot** taken before each cutover; ETL is re-runnable so a failed load is dropped and replayed, not patched in place.
- **Finance freeze window** for the Fees cutover with a documented manual-receipt fallback and reconciliation checklist.
- No destructive change to legacy data during the migration period (read-only bridge).

## 7.5 Testing strategy

- **Reconciliation tests** (data): row counts, financial totals, outstanding balances, marks/grade recomputation parity vs. legacy.
- **Domain unit/feature tests** for every rebuilt service and policy (authorization is now enforced and must be tested).
- **Contract tests** for the API (legacy-shape compatibility shim + new v1 contract).
- **Concurrency tests** for receipt-number issuance and payment-callback idempotency.
- **Regression suite** for the report-card/grading engine across each board template.
- **UAT** per slice with school-side power users (cashiers, exam coordinators).

## 7.6 Implementation slices

Slices are sized to be **independently reviewable and approvable**, ordered to minimise rework. Complexity is **S/M/L/XL**.

### Slice 0 — Foundation Platform & Migration Harness — Complexity **L**

- **Scope:** Laravel 12 skeleton, modular structure, Tailwind/Livewire shell, CI/CD, environments; Shared platform: **RBAC, Audit, Sequences, Money, Notification dispatcher, Queue + Scheduler**; secrets management; the **ETL harness + data-quality profiler + field-mapping dictionary**; tenancy + academic-year scaffolding.
- **Dependencies:** none (enabler for all).
- **Risks:** under-investing here propagates defects; tenancy/year-scoping decisions are hard to change later.
- **Why first:** every other slice consumes these primitives; fixes Critical S-3/S-4/S-5 and the platform half of D-2.

### Slice 1 — Identity, Access & Organisation — Complexity **L**

- **Scope:** schools, academic years, boards, designations; unified users/roles/permissions; hashed credentials for all identity types; Sanctum API auth; login/audit events; migrate `users`/`user_master`/`externaluser_master`/`user_authorisations` into the new RBAC; structured login history.
- **Dependencies:** Slice 0.
- **Risks:** mapping 3 legacy permission schemes into 1 without privilege drift; **fixes S-1/S-2/S-7** (credential + authz Criticals).
- **Complexity driver:** permission reconciliation + credential rehash/cutover.

### Slice 2 — Student Information (identity collapse) — Complexity **XL**

- **Scope:** canonical `students` + `student_enrolments`; normalise the 220-column god table into focused tables; documents, photos, transport link, field-level permissions; GR/roll allocation.
- **Dependencies:** Slices 0–1.
- **Risks:** **the per-year de-duplication is the single hardest data problem (D-3)**; orphan resolution; high downstream blast radius.
- **Complexity driver:** identity collapse + every other academic/finance module depends on it.

### Slice 3 — Academic Structure & Admissions — Complexity **L**

- **Scope:** standards/divisions/sections/subjects/definitions/staff-subject; admissions pipeline (forms → scrutiny → activation → conversion) incl. board variants and admission fees/installments.
- **Dependencies:** Slices 0–2.
- **Risks:** board-specific form/scrutiny rules need stakeholder confirmation (Phase 8 open questions).

### Slice 4 — Attendance, Examinations & Report Cards — Complexity **XL**

- **Scope:** attendance + staff register; exam masters/timetables; marks entry (internal + term); grading engine (scholastic/co-scholastic, ICSE); descriptive remarks; **report-card + result-statement generation** (multiple board templates); exam result analysis.
- **Dependencies:** Slices 0–3.
- **Risks:** highest functional complexity; grade computation parity with legacy is a hard acceptance bar; template fidelity per board.

### Slice 5 — Fees, Finance & Transport Fees — Complexity **XL**

- **Scope:** fee structures/labels/installments; **transaction-safe receipt issuance (fixes D-2)**; cash/cheque/PDC/online collection; CCAvenue/PayU behind a gateway abstraction with **idempotent callbacks**; fines, refunds, advances, outstanding/missed-payment tracking; bus fees + bus receipts; Tally export; daily collection as a queued scheduled job (replaces public cron).
- **Dependencies:** Slices 0–2 (and 3 for class-based fees); payment integrations.
- **Risks:** **money-critical** — concurrency, reconciliation, dual-run verification, freeze window; the slice with the most reputational/financial exposure.
- **Why late:** depends on stable students/academics + Sequences; rework cost of building it early is highest.

### Slice 6 — Communication, Online Exam & Online Learning — Complexity **L**

- **Scope:** announcements/homework/messaging via unified notification service (SMS/email/FCM, delivery status); online-exam delivery + auto-grading at scale (with archival/partitioning for the 3.26M-row dataset); video lectures + Zoom.
- **Dependencies:** Slices 0–2 (audience), notification platform from Slice 0.
- **Risks:** large-volume online-exam data migration/archival; FCM decoupled from request path.

### Slice 7 — Inventory/Store/Procurement, Library & Public CMS — Complexity **M**

- **Scope:** store catalogue/cart/orders/fulfilment; procurement (POs/vendors/stock); library; public CMS (careers/events/feedback/sliders/pages).
- **Dependencies:** Slice 0–1 (and payments for store checkout).
- **Risks:** lowest coupling — good candidate to parallelise once the platform is stable.

### Cross-cutting — Reporting & Analytics — folded into each slice + a consolidation pass

- Each domain ships its core reports; a final consolidation builds cross-domain dashboards (consolidated/360°/strength), scheduled delivery, and self-service reporting.
  **Recommended order:** 0 → 1 → 2 → 3 → 4 → 5 → 6 → 7, with **7 (and parts of 6)** parallelisable after Slice 2 if capacity allows. Finance (5) must not precede a verified Students (2).

---

# PHASE 8 — Review Gates

## 8.1 Executive Summary

_(see top of document)_ — Functionally rich, production-proven ERP; technically burdened by legacy practices with a Critical cluster around finance integrity, data integrity, and credential handling. Recommended: strangler-fig rebuild on Laravel 12 across 17 domains / 8 slices, foundation-first, finance-last.

## 8.2 Current System Overview

Yii2 advanced app (139 backend + 46 frontend canonical controllers, ~1,132 views, ~420 models), MariaDB with 166 tables, ~67 schools, multi-year `txtYear` partitioning, native mobile app on a 3,890-line JSON API. Custom flag/menu authorization, HTTP cron, vendored libraries, ~948 dated backup files.

## 8.3 Future Architecture Overview

Laravel 12 modular monolith; Livewire/Alpine/Tailwind UI; Sanctum API; unified RBAC + structured audit; queue/scheduler for all async work; normalized, FK-enforced, utf8mb4 schema with academic year as a dimension (no per-year duplication); transaction-safe financial sequences; integrations behind swappable adapters with secrets out of source.

## 8.4 Migration Roadmap

Strangler-fig, domain-by-domain, legacy-authoritative until per-slice verification. Order: **Foundation → Identity/Org → Students(identity collapse) → Academics/Admissions → Attendance/Exams/Report Cards → Fees/Finance/Transport → Communication/OnlineExam/Learning → Inventory/Library/CMS**, with a reporting consolidation pass. Idempotent ETL, reconciliation testing, per-slice rollback, finance freeze window.

## 8.5 Open Questions (require stakeholder input before/within each slice)

1. **Student identity key:** what uniquely identifies a student across years/schools (GR number? a composite)? This drives the Slice 2 identity collapse.
2. **Multi-school future:** is true multi-tenant SaaS (many schools, isolation guarantees) a goal, or is the current ~67-school single-DB model sufficient? Affects tenancy design in Slice 0/1.
3. **Board coverage:** exact set of boards and the authoritative report-card/grading rules per board (CBSE/ICSE/SSC/state/pre-primary) — needed for Slice 4 fidelity.
4. **Admissions workflow:** confirm the real state machine (scrutiny stages, approval authorities, fee-gating) behind `scrutiny`/`activation` tables.
5. **Payment providers:** which gateways remain in scope; reconciliation/refund approval policy; is Tally the only accounting hand-off?
6. **Mobile app:** can the app be updated to the new API contract, or must a legacy-compatible response shim persist (and for how long)?
7. **Data retention/compliance:** retention periods, erasure obligations, consent capture (DPDP-style) — scope for Phase 5 P2 items.
8. **Online-exam history:** must all ~3.26M answer rows migrate live, or can historical years be archived cold?
9. **Cutover calendar:** which academic-year boundary is the target cutover window for finance?

## 8.6 Risks (top)

- **R1 (Critical):** Financial receipt-number races and payment-callback non-idempotency → must be designed out in Slice 5; dual-run reconciliation mandatory.
- **R2 (Critical):** Student identity collapse (D-3) is the hardest migration; getting the matching key wrong corrupts every downstream domain.
- **R3 (High):** Latent orphans from absent FKs (D-1) will surface under stricter schema; budget a cleansing pass.
- **R4 (High):** Hidden business rules buried in the 948 backup forks / fat controllers may be missed — mitigate with UAT and parity testing per slice.
- **R5 (Medium):** Charset/mojibake correctness for regional-language data.
- **R6 (Medium):** Mobile-app cutover coupling — needs the compatibility shim and a coordinated app release.
- **R7 (Medium):** Scope creep from gap-analysis P2/P3 items during rebuild — keep them on the roadmap, not in the critical slices.

## 8.7 Recommendations

1. **Approve a strangler-fig rebuild**, not an automated port.
2. **Invest in Slice 0** (platform + migration harness) before any feature work — it pays down the Critical platform debts immediately.
3. **Resolve the student-identity key (R2/Open-Q1) early** — it blocks Slice 2 and everything after.
4. **Treat Finance (Slice 5) as a controlled, reconciled, freeze-window cutover** with manual fallback.
5. **Rotate all leaked secrets** (SMTP, SMS, cookie key, DB) at cutover regardless of slice timing.
6. **Establish parity/UAT acceptance criteria per slice** (especially grading and finance) as the definition of "done".
7. **Freeze the legacy repo's backup-file habit** going forward — the rebuild uses real version control, migrations, and CI.

---

## Appendix A — Inventory at a glance

- App PHP files (excl. vendor): **~2,958**; dated backup files: **~948**.
- Canonical controllers: **139 backend / 46 frontend**; views: **~1,132**; models: **~452**.
- DB: **166 tables**, **2 FKs**, **154 InnoDB / 12 MyISAM**, **138 latin1 / 13 utf8mb3 / 15 utf8mb4**, `txtYear` on **59 tables**.
- Largest datasets: `student_onlinetest_question_answers_result` ≈ **3.26M**, `users_activity` ≈ **602k**, `subject_definition_category` ≈ **282k**, `stock_activity` ≈ **110k**, `staff_daily_register` ≈ **69k**. Schools ≈ **67**, staff users ≈ **457**.

## Appendix B — Confirmed integrations

CCAvenue + PayU (payments), `sendsms.sandeshwala.com` (SMS), Firebase FCM (push), Zoom (live classes), PHPMailer/SMTP (email), Google API client (vendored), Tally (accounting export).

_End of blueprint — planning phase. No implementation code, Laravel files, or migrations are included by design._
