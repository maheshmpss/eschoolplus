# Audit subsystem

Structured audit on every write (B.1#10). Replaces the legacy free-text
`users_activity` (U-2) and loose `users_logs`.

## Usage

```php
use App\Support\Audit\Concerns\Auditable;

class School extends Model {
    use Auditable;
    protected array $auditExclude = ['password']; // never logged
}
```

Every create/update/delete then writes an `audit_logs` row with actor (id +
denormalised label), `school_id`/`academic_year_id`, the **old→new JSON diff**
(changed fields only), and request ip/agent/url. Updates that touch only
excluded fields produce no entry (signal, not noise).

Authentication events (login/logout/failure/lockout/password-reset) are captured
separately in `auth_events` by `AuthEventSubscriber`.

**Files:** `Concerns/Auditable`, `Observers/AuditObserver`, `Models/AuditLog`,
`Models/AuthEvent`, `Listeners/AuthEventSubscriber`. Both tables are append-only.
