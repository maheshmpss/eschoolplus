# eSchoolPlus — Slice 1 Permission Catalogue

**Slice:** 1 — Identity, Access & Organisation
**Companion to:** `eSchoolPlus_Slice1_Field_Mapping_Dictionary.md` (§6–8 permission reconciliation, §5c role derivation)
**Status:** 🟢 **REVIEWED & SIGNED OFF (2026-06-25). Vocabulary + role map wired; grant load still pending the second HALT.** Open questions OQ-1…OQ-8 resolved below (§4a). The permission vocabulary and role-derivation map are being wired; **no legacy user→grant data is loaded** — that awaits the dry-run reconciliation diff at the second HALT.
**Provenance:** generated directly from the authoritative legacy dump (`eschoolplus_legacy`, read-only `eschoolplus_ro`) on 2026-06-25 — `backend_menubar` (13 rows) + `backend_menubar_sublink` (133 rows) + `extra_buttons`. Counts below are live, not estimated.

> **Invariant (B.1#2):** in the new system, **menu/UI visibility is _derived from_ the permissions a role holds — never the reverse.** This catalogue defines the permission vocabulary; the legacy menu tree is only its *source*, not its runtime authority. (Kills legacy defect S-7: client-side menu hiding masquerading as authorization.)

---

## 1. The legacy permission surface (what's actually there)

The real surface is **not** the 13 top-level menus — those are nav headers. It lives in the **sublinks** and their **`extra_buttons`**:

| Source | Rows | Role in the surface |
|---|---|---|
| `backend_menubar` | **13** | Top-level nav groups (2 hidden: *Login Details*, *Invoicing*). Not grantable. |
| `backend_menubar_sublink` (containers, `controller = '#'`) | **14** | Mid-level groupings (e.g. *School Fees*, *Online Exam*, *User Management*). Not grantable. |
| `backend_menubar_sublink` (real screens, `controller ≠ '#'`) | **119** | The grantable surface — one screen = one controller endpoint = one `*.view` permission. |
| `extra_buttons` (per screen) | 12 distinct verbs | Fine-grained in-screen actions layered onto a screen (export, print, pay, refund …). |

**Resulting proposed vocabulary: 193 distinct permissions** — 108 `*.view` (screen access) + 85 action permissions. Naming follows the existing Slice 0 convention in `App\Support\Rbac\Permissions`: **`<area>.<resource>.<action>`** (e.g. `fees.fees.pay`, `students.studentmaster.export`).

### 1a. Action-verb vocabulary (from `extra_buttons`)

| Legacy button | Occurrences | → permission action | Notes |
|---|---|---|---|
| Export | 61 | `export` | by far the most common action |
| Print | 14 | `print` | |
| Save Details | 7 | `edit` | a "save" on an edit screen |
| Pay Fee | 3 | `pay` | fee collection |
| Refund Fee | 3 | `refund` | |
| Search | 2 | `search` | filtered query screens |
| Transfer | 1 | `transfer` | student transfer |
| Approve | 1 | `approve` | admission enquiry approval |
| Fulfill | 1 | `fulfill` | sales-order fulfilment |
| Move To Receipt | 1 | `move_to_receipt` | missed-payment reconciliation |
| Manage Item | 1 | `manage` | invoicing item management |
| Save RollNo | 1 | `assign_rollno` | roll-number assignment |

> **Open question (catalogue granularity, OQ-8 below):** the legacy menubar exposes only *screen access* + these action buttons. Classic **CRUD (create / edit / delete)** is implicit per controller and **not** represented in the menu table. This draft mints `*.view` + the explicit button actions only. Whether to additionally mint `create`/`update`/`delete` per resource (vs. fold them under `view` until each domain slice refines its own policy) is a decision for review — flagged, not guessed.

---

## 2. Catalogue by area

Each row is a legacy screen → its proposed permission(s). `›` denotes the legacy container grouping. *(hidden)* = `visibility = 0` in legacy (screen exists but was nav-hidden; included for completeness — load decision per screen at review).

### `master` — Master Data  *(30 screens)*

| Legacy screen | Controller / action | Extra buttons | Proposed permission(s) |
|---|---|---|---|
| Academic Year Management | `academicyear` | Export | master.academicyear.view<br>master.academicyear.export |
| Activity Calendar | `activity` | Export | master.activity.view<br>master.activity.export |
| Bank Master | `bankmaster` | Export | master.bankmaster.view<br>master.bankmaster.export |
| Blood Group Management | `bloodgroup` | Export | master.bloodgroup.view<br>master.bloodgroup.export |
| Bus Management › Bus Number | `bus` | — | master.bus.view |
| Bus Management › Bus Shift | `busshift` | — | master.busshift.view |
| Bus Management › Bus Stops | `busstop` | Export | master.busstop.view<br>master.busstop.export |
| Bus Receipt Management _(hidden)_ | `busreceipt` | — | master.busreceipt.view |
| Caste Management | `castemaster` | Export | master.castemaster.view<br>master.castemaster.export |
| Category Management | `castecategory` | Export | master.castecategory.view<br>master.castecategory.export |
| Category Master _(hidden)_ | `categorymaster` | — | master.categorymaster.view |
| Curriculum Master | `courses` | Export | master.courses.view<br>master.courses.export |
| Designation Management | `designation` | — | master.designation.view |
| Division Management | `divisionmaster` | Export | master.divisionmaster.view<br>master.divisionmaster.export |
| Fees Settings › Fee Labels | `feelabels` | Export | master.feelabels.view<br>master.feelabels.export |
| Fees Settings › Fee Labels Visibility | `feelabels` / `visibility` | — | master.feelabels.view |
| Fees Settings › Other Fee Master | `otherfeemaster` | — | master.otherfeemaster.view |
| Fees Settings › Tally Fee Heads | `tallyfeeheads` | Export | master.tallyfeeheads.view<br>master.tallyfeeheads.export |
| Fine Master | `fine` | Export | master.fine.view<br>master.fine.export |
| Holidays Management | `holidayslist` | Export | master.holidayslist.view<br>master.holidayslist.export |
| House Master | `housemaster` | Export | master.housemaster.view<br>master.housemaster.export |
| Invoicing Receipt Management | `invoicingreceipt` | — | master.invoicingreceipt.view |
| New Admission Installments | `newadmissioninstallments` | — | master.newadmissioninstallments.view |
| Receipt Management | `receipt` | — | master.receipt.view |
| Religion Management | `religionmaster` | Export | master.religionmaster.view<br>master.religionmaster.export |
| School Master | `schoolmaster` | Export | master.schoolmaster.view<br>master.schoolmaster.export |
| Standard Management | `standardmaster` | Export | master.standardmaster.view<br>master.standardmaster.export |
| Student Attendance Visibility | `studentattendancedisplay` | Export | master.studentattendancedisplay.view<br>master.studentattendancedisplay.export |
| Subject Category Master | `subjectcategory` | Export | master.subjectcategory.view<br>master.subjectcategory.export |
| Subject Master | `subjectmaster` | Export | master.subjectmaster.view<br>master.subjectmaster.export |

### `students` — Student Management  *(10 screens)*

| Legacy screen | Controller / action | Extra buttons | Proposed permission(s) |
|---|---|---|---|
| Admission Inquiries _(hidden)_ | `admissionformenquiry` | Export,Approve | students.admissionformenquiry.view<br>students.admissionformenquiry.export<br>students.admissionformenquiry.approve |
| Announcements | `announcements` | Save Details | students.announcements.view<br>students.announcements.edit |
| Assign Bus Stop | `busstopassign` / `assignbusstop` | Save Details | students.busstopassign.view<br>students.busstopassign.edit |
| Attendance | `attendance` | Search | students.attendance.view<br>students.attendance.search |
| Attendance Reports | `attendance` / `report` | Search,Print,Export | students.attendance.view<br>students.attendance.search<br>students.attendance.print<br>students.attendance.export |
| Bulk Edit Student Details | `grno` / `assigngrno` | Save Details | students.grno.view<br>students.grno.edit |
| Homework | `homework` | Save Details | students.homework.view<br>students.homework.edit |
| ID Card Printing | `idcardprinting` | Save Details | students.idcardprinting.view<br>students.idcardprinting.edit |
| Student Details | `studentmaster` | Transfer,Print,Export | students.studentmaster.view<br>students.studentmaster.transfer<br>students.studentmaster.print<br>students.studentmaster.export |
| Username & Passwords | `usernamepassword` | Export | students.usernamepassword.view<br>students.usernamepassword.export |

### `fees` — Fees  *(14 screens)*

| Legacy screen | Controller / action | Extra buttons | Proposed permission(s) |
|---|---|---|---|
| Bus Fees › Bus Fees Collection Statement | `printbusstatement` | Export,Print | fees.printbusstatement.view<br>fees.printbusstatement.export<br>fees.printbusstatement.print |
| Bus Fees › Fees Refund _(hidden)_ | `feesrefundbus` | Print,Refund Fee,Export | fees.feesrefundbus.view<br>fees.feesrefundbus.print<br>fees.feesrefundbus.refund<br>fees.feesrefundbus.export |
| Bus Fees › Outstanding Bus Fee Statement | `outstandingbusfee` | Export,Print | fees.outstandingbusfee.view<br>fees.outstandingbusfee.export<br>fees.outstandingbusfee.print |
| Bus Fees › Pay Bus Fees | `busfees` | Pay Fee,Export,Print | fees.busfees.view<br>fees.busfees.pay<br>fees.busfees.export<br>fees.busfees.print |
| Bus Fees › Post Dated Cheques _(hidden)_ | `postdatedchequesbus` | Export | fees.postdatedchequesbus.view<br>fees.postdatedchequesbus.export |
| Bus Fees › Print Bus Receipts | `printbusreceipts` | — | fees.printbusreceipts.view |
| School Fees › Fees Collection Statement | `printstatement` | Print,Export | fees.printstatement.view<br>fees.printstatement.print<br>fees.printstatement.export |
| School Fees › Fees Refund _(hidden)_ | `feesrefund` | Print,Refund Fee,Export | fees.feesrefund.view<br>fees.feesrefund.print<br>fees.feesrefund.refund<br>fees.feesrefund.export |
| School Fees › Other Fee | `otherfeerecp` | Export | fees.otherfeerecp.view<br>fees.otherfeerecp.export |
| School Fees › Outstanding Fee Statement | `outstandingfee` | Print,Export | fees.outstandingfee.view<br>fees.outstandingfee.print<br>fees.outstandingfee.export |
| School Fees › Pay Advance Fee | `feespaidinadvance` | Export | fees.feespaidinadvance.view<br>fees.feespaidinadvance.export |
| School Fees › Pay School Fees | `fees` | Print,Pay Fee,Export | fees.fees.view<br>fees.fees.print<br>fees.fees.pay<br>fees.fees.export |
| School Fees › Post Dated Cheques _(hidden)_ | `postdatedcheques` | Export | fees.postdatedcheques.view<br>fees.postdatedcheques.export |
| School Fees › Print Receipts | `printreceipts` | — | fees.printreceipts.view |

### `exams` — Examination  *(15 screens)*

| Legacy screen | Controller / action | Extra buttons | Proposed permission(s) |
|---|---|---|---|
| Internal Exam › Internal Marks | `internalmarks` | — | exams.internalmarks.view |
| Offline Exam › Assessment Sheet | `assessmentsheet` | — | exams.assessmentsheet.view |
| Offline Exam › Consolidated Report | `consolidatedreport` | — | exams.consolidatedreport.view |
| Offline Exam › Entry of Descriptive Remarks | `entryofdescriptiveremarks` | — | exams.entryofdescriptiveremarks.view |
| Offline Exam › Entry of Marks | `entryofmarks` | — | exams.entryofmarks.view |
| Offline Exam › Exam Master | `exammaster` | Export | exams.exammaster.view<br>exams.exammaster.export |
| Offline Exam › Exam Result Analysis | `examresultanalysis` | — | exams.examresultanalysis.view |
| Offline Exam › Print Report Card | `printreportcard` | — | exams.printreportcard.view |
| Offline Exam › Print Result Statement | `printresultstatement` | — | exams.printresultstatement.view |
| Offline Exam › Subject Definition | `subjectdefinition` | — | exams.subjectdefinition.view |
| Online Exam › Grading System | `gradingsystem` | Export | exams.gradingsystem.view<br>exams.gradingsystem.export |
| Online Exam › Manage Online Exam | `onlinetest` | — | exams.onlinetest.view |
| Online Exam › Questions | `question` | — | exams.question.view |
| Online Exam › Random Question Test | `onlinetestrandomquestions` | — | exams.onlinetestrandomquestions.view |
| Online Exam › View Results | `viewresults` | Export | exams.viewresults.view<br>exams.viewresults.export |

### `admissions` — Admission  *(5 screens)*

| Legacy screen | Controller / action | Extra buttons | Proposed permission(s) |
|---|---|---|---|
| Admission Forms | `preprimaryadmissionform` | — | admissions.preprimaryadmissionform.view |
| CBSE Admission Form Settings | `cbseformactivation` / `create` | — | admissions.cbseformactivation.view |
| Final List | `preprimaryadmissionform` / `finallist` | — | admissions.preprimaryadmissionform.view |
| Scrutiny List | `preprimaryadmissionform` / `scrutinydata` | — | admissions.preprimaryadmissionform.view |
| SSC Admission Form Settings | `sscformactivation` / `create` | — | admissions.sscformactivation.view |

### `invoicing` — Invoicing  *(4 screens)*

| Legacy screen | Controller / action | Extra buttons | Proposed permission(s) |
|---|---|---|---|
| Fees Refund | `feesrefundinvoicing` | Print,Refund Fee,Export | invoicing.feesrefundinvoicing.view<br>invoicing.feesrefundinvoicing.print<br>invoicing.feesrefundinvoicing.refund<br>invoicing.feesrefundinvoicing.export |
| Invoicing | `invoicing` | Export,Print | invoicing.invoicing.view<br>invoicing.invoicing.export<br>invoicing.invoicing.print |
| Item Group | `itemgroupmaster` | — | invoicing.itemgroupmaster.view |
| Item Management | `itemmanagement` | Manage Item | invoicing.itemmanagement.view<br>invoicing.itemmanagement.manage |

### `payments` — Payments  *(2 screens)*

| Legacy screen | Controller / action | Extra buttons | Proposed permission(s) |
|---|---|---|---|
| Missed Payments | `missedpayments` | Export,Move To Receipt | payments.missedpayments.view<br>payments.missedpayments.export<br>payments.missedpayments.move_to_receipt |
| Online Payments | `onlinepayments` | Export | payments.onlinepayments.view<br>payments.onlinepayments.export |

### `reports` — Reports  *(9 screens)*

| Legacy screen | Controller / action | Extra buttons | Proposed permission(s) |
|---|---|---|---|
| 360 <sup>°</sup> Report › Students 360° Fee View | `threesixtyfeereport` | — | reports.threesixtyfeereport.view |
| 360 <sup>°</sup> Report › Students 360° view | `threesixtyreport` | — | reports.threesixtyreport.view |
| Attendance Report (Sem Wise) | `attendencereport` | — | reports.attendencereport.view |
| Logs › Backend User Logs | `general/backendlogs` | — | reports.general/backendlogs.view |
| Online Exam Report › Consolidated Report | `studentexamreport` | — | reports.studentexamreport.view |
| Online Exam Report › Division Wise Report | `classreport` | — | reports.classreport.view |
| Online Exam Report › Standard Wise Report | `viewreportstandardwise` | — | reports.viewreportstandardwise.view |
| Online Exam Report › Student Wise Report | `studentreport` | — | reports.studentreport.view |
| Strength Analysis | `strengthanalysis` | — | reports.strengthanalysis.view |

### `settings` — Settings  *(10 screens)*

| Legacy screen | Controller / action | Extra buttons | Proposed permission(s) |
|---|---|---|---|
| User Management › Internal Users | `internalusers` / `usersmanagement` | Export | settings.internalusers.view<br>settings.internalusers.export |
| User Management › Staff Daily Register | `staffdailyregister` | — | settings.staffdailyregister.view |
| User Management › Staff ID Card | `useridcardprinting` | — | settings.useridcardprinting.view |
| User Management › Staff | `staff` / `staffmanagement` | — | settings.staff.view |
| Utilities › Assign Roll No | `rollno` / `assignrollno` | Save RollNo | settings.rollno.view<br>settings.rollno.assign_rollno |
| Utilities › Export To Tally | `exporttotally` | — | settings.exporttotally.view |
| Utilities › SMS Manager | `smsmanager` | — | settings.smsmanager.view |
| Utilities › SMS Notifier | `sms` | — | settings.sms.view |
| Utilities › Transfer Data | `transferdata` | — | settings.transferdata.view |
| Utilities › Transfer Subject Defination | `transfersubjectdefinition` | — | settings.transfersubjectdefinition.view |

### `ecomm` — E-Comm / Store  *(16 screens)*

| Legacy screen | Controller / action | Extra buttons | Proposed permission(s) |
|---|---|---|---|
| Ecomm User Management | `ecommusers` / `usersmanagement` | Export | ecomm.ecommusers.view<br>ecomm.ecommusers.export |
| Missed Payments | `missedpayments` / `ecomm` | Export | ecomm.missedpayments.view<br>ecomm.missedpayments.export |
| Products Category | `productcategory` | Export | ecomm.productcategory.view<br>ecomm.productcategory.export |
| Products | `products` | Export | ecomm.products.view<br>ecomm.products.export |
| Products Publication/Brand | `productpublicationbrand` | Export | ecomm.productpublicationbrand.view<br>ecomm.productpublicationbrand.export |
| Purchase Order | `purchaseorder` | Export | ecomm.purchaseorder.view<br>ecomm.purchaseorder.export |
| Reports › Brand Wise Report | `ecommreport` / `brandwisereport` | — | ecomm.ecommreport.view |
| Reports › Daily Report | `ecommreport` | — | ecomm.ecommreport.view |
| Reports › Item Ledger Report | `ecommreport` / `itemwiseledger` | Export | ecomm.ecommreport.view<br>ecomm.ecommreport.export |
| Reports › Item No Purchase Report | `ecommreport` / `itemnopurchases` | — | ecomm.ecommreport.view |
| Reports › Item Purchase Report | `ecommreport` / `itempurchases` | Export | ecomm.ecommreport.view<br>ecomm.ecommreport.export |
| Reports › No Purchase Report | `ecommreport` / `nopurchases` | — | ecomm.ecommreport.view |
| Reports › Standard Wise Report | `ecommreport` / `standardwisereport` | — | ecomm.ecommreport.view |
| Sales Orders | `purchase` | Export,Fulfill | ecomm.purchase.view<br>ecomm.purchase.export<br>ecomm.purchase.fulfill |
| Stock Master | `stockmaster` | Export | ecomm.stockmaster.view<br>ecomm.stockmaster.export |
| Vendor Master | `vendor` | Export | ecomm.vendor.view<br>ecomm.vendor.export |

### `library` — E-Library  *(2 screens)*

| Legacy screen | Controller / action | Extra buttons | Proposed permission(s) |
|---|---|---|---|
| E-Library › Upload Ebook (PDF) | `books` | Save Details | library.books.view<br>library.books.edit |
| E-Library › Upload Video | `video` | Save Details | library.video.view<br>library.video.edit |

### `comms` — Communication  *(1 screens)*

| Legacy screen | Controller / action | Extra buttons | Proposed permission(s) |
|---|---|---|---|
| Parent Communication | `communication` | — | comms.communication.view |

### Excluded / orphaned

| Screen | Controller | Why excluded |
|---|---|---|
| Division Master | `division` | `menu_id = 8` — references a **deleted parent menu** (only 13 menus exist; 8 is not one). Superseded by *Master Data › Division Management* (`divisionmaster`, sid 43). Treat as legacy debris; **do not mint a permission**. |

> *E-Library* parent menu (`menu_id 21`, visible) carries **no direct grantable screens** of its own; its real screens (*Upload Ebook*, *Upload Video*) live under *Settings › Utilities › E-Library* and are catalogued under `library` above.

---

## 3. Role-derivation findings — validated against real `users` data (252 live rows)

The Field-Mapping Dictionary §5c proposed a derivation rule **before** the data was inspected. Running it against the real distribution surfaces several rules that **derive zero users** or are **ambiguous**. Per E.2 ("ambiguity halts") these are raised as open questions, not guessed.

### 3a. Actual distribution (cross-tab of the four signals)

| `user_type` | `master_admin` | `location_admin` | `staff_designation` | n | Provisional role | Confidence |
|---|---|---|---|---|---|---|
| internal | 1 | 1 | (null) | 25 | **School Admin** *or* Super Admin — see OQ-2 | ⚠️ ambiguous |
| internal | 1 | 0 | (null) | 7 | **Super Admin** *or* School Admin — see OQ-2 | ⚠️ ambiguous |
| ecomm | 1 | 1 | (null) | 1 | type↔flag conflict — see OQ-6 | ⚠️ ambiguous |
| staff | null | null | CLASS TEACHER | 98 | **Teacher** | ✅ high |
| staff | null | null | ASST. TEACHER | 56 | **Teacher** | ✅ high |
| staff | null | null | TEACHER | 31 | **Teacher** | ✅ high |
| staff | null | null | (blank/null) | 16 | Teacher (default) — see OQ-4 | 🟡 medium |
| staff | null | null | CO-ORDINATOR | 5 | **Academic Coordinator**? — see OQ-4 | ⚠️ ambiguous |
| internal | 0 | 0 | JUNIOR CLERK | 3 | Accounts *or* Admission Clerk? — OQ-4 | ⚠️ ambiguous |
| internal | 0 | 0 | (blank/null) | 7 | unmapped — OQ-4 | ⚠️ ambiguous |
| internal | 0 | 0 | CO-ORDINATOR | 1 | **Academic Coordinator**? — OQ-4 | ⚠️ ambiguous |
| ecomm | 0 | 0 | (null) | 1 | **Store Manager** | 🟡 medium |
| null | 0 | 0 | (null) | 1 | unclassifiable — OQ-7 | ⚠️ ambiguous |
| **Total** | | | | **252** | | |

185 of 252 (the three teacher designations) map cleanly to **Teacher**. Everything else needs a decision.

### 3b. Findings that revise the dictionary's §5c assumptions

- **F-A — `role_id` is dead.** 251/252 rows are `NULL`; exactly **one** user (`user_id 4`) has `role_id = 8`, and there is **no `roles` lookup table** to resolve `8`. That user is already classified as an admin by its flags (`master_admin=1, location_admin=1`). **The `role_id` value `8` cannot be mapped** — it is residual (OQ-1). Recommendation: treat `role_id` as legacy-dead and drop it, **subject to sign-off**.
- **F-B — No `location_admin`-only users exist (count = 0).** Every `location_admin = 1` row is *also* `master_admin = 1`. The dictionary's rule *"`location_admin=1` (not master) → School Admin"* therefore **derives zero users**. The Super-Admin/School-Admin split must come from the `(master, location)` *combination*, not `location_admin` alone (OQ-2).
- **F-C — `user_type` is `staff | internal | ecomm | null`, not `internal | external`.** There are **no `user_type='external'` users** in `users`, yet `externaluser_master` holds **9,114** grant rows. External users are evidently a **separate identity population**, not a flag on `users` (OQ-3). The dictionary's "`user_type='external'` → constrained role" rule has no source rows here.
- **F-D — `master_admin=1` is broad (33/252 ≈ 13%).** Mapping *all* of them to **Super Admin** (as §5c literally states) would mint 33 cross-tenant super-admins — a privilege-escalation risk against the "no privilege drift" acceptance test. The `(1,1)` vs `(1,0)` distinction likely separates school-scoped admins from true super-admins (OQ-2).
- **F-E — `Accounts/Cashier` and `Admission Clerk` have no derivable source users.** No `users` row carries an accountant or admission designation (the accountant designations in `designation_master` were only added 2025-09 and are unused). These seeded roles would be **empty at migration** unless assigned by another signal (OQ-5).
- **F-G — `user_authorisations` is NOT empty.** Dictionary flag F3 guessed it might be unpopulated; it actually holds **1,803 rows**. The three-scheme reconciliation must include it.

### 3c. Legacy grant-scheme populations (sizing for the *second* HALT — grant load)

The role above is *who you are*; the grant schemes are *what you may do*. These are **not** loaded in this step — surfaced here only to size the reconciliation and to be reconciled (dry-run + diff) before any write:

| Scheme | Table | Rows | **Live users** | **Orphaned** | Shape |
|---|---|---|---|---|---|
| `users` flags | `users` | 252 | 252 | 0 | role-derivation signals (above) |
| Serialized menu blobs | `user_master` | 32 | **1** (`user 4`) | **31** (deleted users) | CSV `submenu_master` of `submenu_id`s = screen-level access; `sub_sub`/`child` empty |
| Row-level button grants | `externaluser_master` | 9,114 | 232 users | 87 users | `(user_id, submenu_id, button_name[CRUD+extras], txtYear)`; full View/Create/Update/Delete |
| Module strings | `user_authorisations` | 1,803 | **1** username | 16 usernames | ancient coarse `(username, module, year)` 2015–2019 |

> **Decisive finding:** the explicit grant schemes are **almost entirely orphaned**. Only **`user 4`** carries a live `user_master` grant; only 1 of 17 `user_authorisations` usernames resolves. The 252 live users' authority therefore comes overwhelmingly from **role derivation**, not stored grants. `externaluser_master` is **deferred wholesale to Slice 2** (OQ-3) — including the 232 live users it touches, which are listed as *deferred* (not lost).

**Acceptance (A.2 Gate 5):** for the reconcilable set, the union of grants from all signals must equal the new role+permission set — **no escalation, no silent loss — proven by test**, with orphaned/deferred/quarantined buckets **explicitly enumerated**. That is the second HALT.

---

## 4. Open questions — require stakeholder decision before wiring (do not guess)

| # | Question | Why it can't be auto-resolved | Affected users |
|---|---|---|---|
| **OQ-1** | Is `role_id = 8` meaningful, or dead? | No `roles` table to resolve `8`; single occurrence. | 1 (`user_id 4`) |
| **OQ-2** | Does `(master=1, location=1)` → **School Admin** (school-scoped) and `(master=1, location=0)` → **Super Admin** (cross-tenant)? Or are all `master=1` → Super Admin (dictionary's literal rule)? | `location_admin` never appears alone; the split is a policy choice with an escalation-risk tradeoff. | 32 |
| **OQ-3** | Are `externaluser_master` users (9,114 grant rows) a separate identity population to be migrated as a constrained role? Where do their identities live? | No `user_type='external'` rows in `users`; identities not yet located. | external pop. |
| **OQ-4** | Designation→role for non-teacher staff: `CO-ORDINATOR` → Academic Coordinator? `JUNIOR CLERK` → Accounts vs Admission vs generic Clerk? Default for **blank/NULL** designation (23 users)? | `designation_master` has no role mapping; clerical titles span multiple target roles. | 6 + 3 + 23 |
| **OQ-5** | Seed `Accounts/Cashier` & `Admission Clerk` **empty**, or back-fill by another signal? | No source users carry those designations. | 0 source |
| **OQ-6** | `ecomm` user `328` has `master_admin=1` **and** `user_type=ecomm` — Super Admin or Store Manager? | Type and flag conflict. | 1 |
| **OQ-7** | `user_id 329`: `user_type=NULL`, all flags `0` — assign a default role or quarantine? | No classifying signal at all. | 1 |
| **OQ-8** | Mint `create/update/delete` per resource now, or only `view` + explicit button actions until each domain slice refines its policy? | Legacy menubar encodes neither; CRUD is implicit per controller. | catalogue-wide |

**Residual `role_id` values that cannot be confidently mapped:** `{ 8 }` (1 user). Per E.2, these **quarantine rather than guess** — the affected user is still classifiable by flags, so no user is left without a role.

### 4a. Decisions — RESOLVED 2026-06-25 (stakeholder sign-off)

These are the binding answers the role-derivation engine and reconciler implement. The bias is **deny-direction**: no automatic privilege escalation.

| # | Decision |
|---|---|
| **OQ-1** | **Quarantine `role_id = 8`** as an unmapped value; derive `user 4` by **flags** (→ School Admin); persist the legacy value as a traceable `users.legacy_role_id` note. |
| **OQ-2** | **Do NOT auto-map `master_admin=1` → Super Admin.** Derive by combination: `(master=1, location=1)` → **School Admin** (school-scoped); `(master=1, location=0)` → **School Admin by default**, Super Admin only for a school-confirmed shortlist (**default: none**). No automatic Super Admin. |
| **OQ-3** | Build the **External User** role + `externaluser_master` mapping machinery now, **defer loading** the 9,114 grants to **Slice 2** (external identities don't exist yet). Reconcile mapping logic now; stage the load. |
| **OQ-4** | `CO-ORDINATOR` → **Academic Coordinator**; teaching titles → **Teacher**; accounts/clerk titles → **constrained `Staff`** (flagged, not guessed); **23 blank/NULL-designation → quarantine, no-permission `Staff`**. |
| **OQ-5** | Seed `Accounts/Cashier` + `Admission Clerk` roles but assign **no users**; no back-fill. |
| **OQ-6** | `ecomm` user `328` → **Store Manager** (domain signal beats the admin flag). |
| **OQ-7** | `user 329` (`user_type=NULL`) → **quarantine, no role** (no-permission). |
| **OQ-8** | Mint **`*.view` + the explicit action/button permissions** the catalogue found — **no speculative CRUD**. Domain slices refine granularity later. (Note: `externaluser_master`'s View/Create/Update/Delete grants ride along in the *deferred* Slice-2 mapping, so no CRUD is lost — only deferred.) |

---

## 5. What is wired now vs. what waits for the second HALT

**Wired this step (vocabulary + role map — no user grants loaded):**
1. Permission vocabulary (`*.view` + catalogue actions) promoted into code from this catalogue.
2. Role-derivation engine implementing §4a, returning assigned / flagged / quarantined / deferred per user.
3. Role→permission grant map; new + existing roles seeded idempotently.
4. **Privilege-drift proof test:** union(legacy grants) == new role/permission set, with quarantined/deferred/orphaned items **explicitly listed**, no silent drop.

**Second HALT (before any real grant load):** dry-run the grant reconciliation (`user_master` live + `externaluser_master` mapping[deferred] + `user_authorisations` + `users` flags) → per-user diff report → review → only then load grants.

_End of catalogue — planning/review artifact. No permissions are minted and no grants are loaded by this document._
