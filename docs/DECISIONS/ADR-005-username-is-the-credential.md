# ADR-005 — Username is the canonical credential; login accepts email or username

**Status:** Accepted · **Slice:** 1 · **Date:** 2026-06-25

## Context

A modern Laravel app defaults to email as the unique login identifier. The
legacy data does not support that: of 252 users, `email` has **100+ collisions**
— one placeholder address (`hpsoftwareconsultant@gmail.com`) is reused 56 times,
another 11 times. `username`, by contrast, is **fully unique with zero blanks**.
The app's `users.email` column carried a `UNIQUE NOT NULL` constraint, which the
real data would immediately violate.

## Decision

Treat **`username` as the canonical unique credential**. Make `users.email`
**nullable** and migrate shared/placeholder emails as **NULL** (MySQL permits
many NULLs under a unique index); keep only genuinely unique emails.

**Login (both web and API) accepts a single credential matched against _either_
email or username.** Resolution is deterministic: an email-shaped value
(`filter_var FILTER_VALIDATE_EMAIL`) is matched against the `email` column,
anything else against `username` — avoiding cross-column ambiguity. So a user
with a unique email may sign in with either, while `username` remains the
guaranteed-unique identifier and the **only** option for the ~123 users whose
email migrated as NULL.

## Consequences

- The user load succeeds without inventing fake-unique emails or dropping users.
- Both `/login` (Livewire) and `/api/v1/auth/login` expose one `credential` field;
  the credential is never assumed to be an email.
- Email-based flows (password reset by email) are unavailable for the ~123 users
  whose email was a shared placeholder — acceptable; they reset by username/admin.
- Bcrypt password hashes are carried verbatim (Laravel verifies bcrypt); the
  legacy `password_text` plaintext column is **never** migrated (B.1#1).
