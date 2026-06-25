# eSchoolPlus — Slice 1 Identity Load: Flagged & Quarantined Users for Review

**Status:** 🟡 Awaiting school confirmation. **Defaults stand until you answer** — every user below is already loaded and can log in; these are the cases where the automated derivation chose a safe default that a human should confirm.
**Generated:** 2026-06-25 from the post-load reconciliation (252/252 assignments verified against the approved derivation, zero drift).
**How to use:** for each section, confirm the default or tell us the correction. We apply changes by re-running the idempotent loader — no data is lost.

The load assigned roles deny-direction: **no automatic Super Admin**, ambiguous cases land on a constrained/no-permission role and are listed here rather than guessed.

---

## A. Multi-school users — primary school assigned, full membership to confirm (67)

**New finding.** These users' legacy `numSchoolCode` is a *comma-separated list* of schools (they work across multiple campuses). The new model stores one `school_id`, so we assigned the **primary (first listed) school** and flagged the rest. Their **role permissions are unaffected**; only their cross-school visibility is narrowed to the primary pending your confirmation (least-privilege default). If multi-school access is required, we will add the membership pivot in a follow-up.

| user_id | username | legacy schools (CSV) | derived role |
|---|---|---|---|
| 4 | admin | 1,2,3,4,5,6 | School Admin |
| 103 | deepali | 1,2,3,5,6 | School Admin |
| 104 | vaibhaviK | 1,2,3 | School Admin |
| 110 | POOJARAJ | 1,2,3,5,6 | School Admin |
| 130 | CHAITALI1977 | 1,2 | Teacher |
| 158 | PRACHI1988 | 2,3 | Teacher |
| 159 | TRUPTI 1986 | 2,3 | Teacher |
| 205 | MEGHANA1997 | 2,3 | Teacher |
| 219 | KAMNA1982 | 2,3 | Teacher |
| 223 | MEGHAR | 1,2,3 | School Admin |
| 224 | ANJALID | 1,2,3 | School Admin |
| 226 | JYOTIG | 1,2,3,5,6 | School Admin |
| 229 | SNEHAL1982 | 2,3 | Teacher |
| 232 | SUNAYANAJ | 2,3 | School Admin |
| 233 | MITALIG | 1,2,3,5,6 | School Admin |
| 234 | PAYALG | 1,2,3,4,5,6 | School Admin |
| 235 | LEENA | 1,2,3,5,6 | School Admin |
| 237 | ratnmala | 1,2,3 | Staff |
| 238 | Namita2022 | 1,2,3 | Staff |
| 239 | Gurukul | 1,2,3,5,6 | School Admin |
| 240 | PRIYANKA | 1,2,3,4 | Staff |
| 244 | samirp | 1,2,3 | School Admin |
| 246 | cbseadmin | 5,6 | School Admin |
| 247 | admissions | 1,2,3,5,6 | School Admin |
| 250 | LEENACBSE | 5,6 | School Admin |
| 271 | KAVITA05 | 2,3 | Staff |
| 276 | NUPUR16 | 2,3 | Teacher |
| 278 | YOGITA20 | 2,3 | Teacher |
| 280 | RAGINI24 | 2,3 | Teacher |
| 281 | VARUNA26 | 2,3 | Staff |
| 282 | SHEKHAR27 | 2,3 | Teacher |
| 283 | SNEHALKUMAR29 | 2,3 | Staff |
| 284 | NIMISHA31 | 2,3 | Staff |
| 301 | HitendraN | 1,2,3,4,5 | School Admin |
| 303 | Primarysection | 1,2 | School Admin |
| 305 | DattaP | 1,2,3,4,5,6,7 | School Admin |
| 306 | vijays | 1,2,3 | School Admin |
| 309 | MadhuraM | 2,3 | Teacher |
| 315 | VarshaK | 2,3 | Teacher |
| 317 | MandaB | 2,3 | Teacher |
| 318 | PREETI | 2,3 | Teacher |
| 328 | maheshm@parasightsolutions.com | 1,2,3,4,5,6,7 | Store Manager |
| 329 | VAISHALI14 | 1,2,3 | Staff |
| 330 | chairman | 1,2,3 | School Admin |
| 333 | bansi138 | 1,2,3 | School Admin |
| 335 | URMILAD | 2,3 | Teacher |
| 336 | APARNAS | 2,3 | Teacher |
| 341 | santoshil | 1,2,3,5,6 | School Admin |
| 342 | admincbse | 5,6 | School Admin |
| 344 | ShraddhaAP | 1,2,3,5,6 | School Admin |
| 346 | kritauser | 1,2,3,4,5,6,7 | Store Manager |
| 372 | RushikeshV | 2,3 | Teacher |
| 380 | mayurip | 1,2 | Teacher |
| 393 | 6thto8thUsers | 2,3 | Staff |
| 395 | PrePrimaryUser | 1,2 | Staff |
| 399 | VRINDA1985 | 5,6 | School Admin |
| 401 | alishaarakh | 5,6 | School Admin |
| 421 | SHINDEV | 5,6 | Teacher |
| 422 | parasighttest | 5,6 | Staff |
| 423 | nareshd | 5,6 | Academic Coordinator |
| 425 | Vaishali | 1,2,3 | Staff |
| 431 | AMITA78 | 5,6 | Academic Coordinator |
| 442 | PriyankaL | 2,3 | Teacher |
| 443 | KimayaP | 2,3 | Teacher |
| 447 | PRASHANT89 | 5,6 | Staff |
| 449 | HITENDRA | 1,2,3,5,6 | School Admin |
| 451 | PriyaK | 2,3 | Teacher |

## B. Super Admin candidates — defaulted to School Admin (7)

Per the approved rule (OQ-2), `master_admin=1, location_admin=0` defaults to **School Admin** (school-scoped). **No user was auto-promoted to Super Admin.** If any of these should be a true cross-tenant Super Admin, name them and we will promote explicitly.

| user_id | username |
|---|---|
| 225 | sandhyab |
| 226 | JYOTIG |
| 233 | MITALIG |
| 234 | PAYALG |
| 290 | SHEETALVR82 |
| 303 | Primarysection |
| 344 | ShraddhaAP |

## C. Quarantined — no-permission Staff (blank designation) (23)

`staff`/`internal` users with **no designation** in the legacy data. Assigned the `Staff` role with **no permissions** (they can log in but do nothing) pending you telling us their real role/designation.

| user_id | username |
|---|---|
| 237 | ratnmala |
| 238 | Namita2022 |
| 240 | PRIYANKA |
| 251 | suyog2003 |
| 270 | SHRILA04 |
| 271 | KAVITA05 |
| 281 | VARUNA26 |
| 283 | SNEHALKUMAR29 |
| 284 | NIMISHA31 |
| 296 | SWAPNA85 |
| 298 | shwetachavan |
| 302 | MEGHA964 |
| 322 | Nishigandha2023 |
| 361 | HARSHALI99 |
| 368 | hpp |
| 373 | SatishR |
| 376 | SunitaA |
| 378 | rutuja94 |
| 384 | SARIKAS |
| 393 | 6thto8thUsers |
| 394 | PrePrimaryUsers |
| 395 | PrePrimaryUser |
| 422 | parasighttest |

## D. Flagged — constrained Staff (clerical titles) (3)

Designation `JUNIOR CLERK` does not map cleanly to a named role. Assigned the constrained `Staff` role, flagged for you to confirm whether these are Accounts, Admission, or general office staff.

| user_id | username | legacy designation |
|---|---|---|
| 424 | VaishaliA | JUNIOR CLERK |
| 425 | Vaishali | JUNIOR CLERK |
| 447 | PRASHANT89 | JUNIOR CLERK |

## E. No-role user — fully unclassifiable (1)

`user_type` is NULL with no admin flags or designation — no signal at all. Loaded (can be authenticated) but assigned **no role**. Please confirm their intended role.

| user_id | username |
|---|---|
| 329 | VAISHALI14 |

## F. E-commerce users → Store Manager (2)

Per OQ-6, `user_type=ecomm` maps to **Store Manager**, overriding the admin flag (user 328 carries `master_admin=1` but is a store user). Confirm if either should instead be an administrator.

| user_id | username | master_admin | location_admin |
|---|---|---|---|
| 328 | maheshm@parasightsolutions.com | 1 | 1 |
| 346 | kritauser | 0 | 0 |

## G. Legacy role_id trace (1)

The only populated legacy `role_id` (value `8`, user `admin`). No legacy roles table exists to resolve it, so it was **not** used to assign a role — `admin` was derived by flags to **School Admin**. The raw value is retained in `users.legacy_role_id` for audit. Confirm whether `role_id=8` carried any meaning.

| user_id | username | legacy role_id | derived role |
|---|---|---|---|
| 4 | admin | 8 | School Admin |

---

_All defaults are reversible via the idempotent loader (`identity:load-slice1`). Send corrections and we re-run; the post-load verifier re-confirms zero drift._
