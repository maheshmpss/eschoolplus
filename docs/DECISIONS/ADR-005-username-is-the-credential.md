# ADR-005 — Username is the unique credential; legacy email is not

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
many NULLs under a unique index); keep only genuinely unique emails. Users
authenticate by username.

## Consequences

- The user load succeeds without inventing fake-unique emails or dropping users.
- Email-based flows (password reset by email) are unavailable for the ~123 users
  whose email was a shared placeholder — acceptable; they reset by username/admin.
- Any future "login with email" feature must account for email being optional and
  not a primary key here.
- Bcrypt password hashes are carried verbatim (Laravel verifies bcrypt); the
  legacy `password_text` plaintext column is **never** migrated (B.1#1).
