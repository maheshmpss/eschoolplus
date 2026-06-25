# ADR-008 — Per-device Sanctum tokens, username login, lockout, structured events

**Status:** Accepted · **Slice:** 1 · **Date:** 2026-06-25

## Context

Slice 1 (B.5) needs an API auth surface for the mobile/staff clients: token
issuance with expiry/refresh, rate-limiting, lockout on repeated failure, and
structured auth-event capture. Constraints from the data and invariants:
`username` is the unique credential, not email (ADR-005); auth events must be
captured structurally (B.1#10); brute force must be contained (S-1); responses
must not enable user enumeration.

## Decision

`/api/v1/auth/*` on Sanctum bearer tokens:

- **Per-device tokens.** Login takes a `device_name`; one live token per device —
  a fresh login or refresh on a device **replaces** that device's token, so a
  leaked token dies at the next legitimate login. Tokens carry an explicit
  `expires_at` (`auth.api.token_ttl_minutes`, default 24h).
- **Refresh rotates.** `/auth/refresh` issues a new token for the same device and
  revokes the presented one (no long-lived refresh secret).
- **Username login, uniform 401.** Authenticate by username; unknown user, wrong
  password, and inactive account all return the **same** `401 Invalid credentials`
  (no enumeration). A `Failed`/`Login` event always fires for the audit trail.
- **Two-layer throttling.** A coarse per-IP `throttle:login` (20/min) guards
  against DoS; a per-`(username, ip)` lockout (`LoginThrottle`, 5 attempts /
  60s) fires Laravel's `Lockout` event and returns `429` with `Retry-After`.
- **Structured events.** Login / logout / failed / lockout all dispatch the
  framework auth events, which the existing `AuthEventSubscriber` writes to
  `auth_events` (the legacy `users_logs`/`login_details` replacement).

## Consequences

- Stolen tokens are short-lived and self-invalidating; no refresh-token secret to
  leak. Clients re-login when a token expires or is rotated out.
- Lockout is keyed by `(username, ip)` so one user's failures can't lock everyone
  behind a shared NAT, and one IP can't brute-force many usernames cheaply.
- Auth monitoring is queryable (`auth_events`) including failed attempts with the
  attempted identifier retained — exactly what brute-force detection needs.
- HTTP surface lives in `App\Domain\Identity\Auth` (slice-owned), thin controller
  over an `IssueDeviceToken` action + `LoginThrottle`. Proven by
  `tests/Feature/Api/AuthTokenTest.php` (10 cases).
