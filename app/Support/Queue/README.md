# Queue conventions

All slow/external work is queued (B.1#7), on Redis + Horizon. Jobs extend
`PlatformJob`, which encodes the conventions:

- **retry-safe:** bounded `tries` with exponential `backoff`;
- **dead-letter:** exhausted jobs log structurally in `failed()`;
- **idempotent:** `onlyOnce()` guards side effects with a stable
  `idempotencyKey()`, so a retry or duplicate dispatch cannot double-apply.

```php
final class IssueReceiptPdf extends PlatformJob {
    public function __construct(public int $receiptId) {}
    protected function idempotencyPayload(): array { return ['receipt' => $this->receiptId]; }
    public function handle(): void {
        $this->onlyOnce(fn () => /* generate + store PDF */);
    }
}
```

## Scheduler — one authenticated cron (B.1#8)

Scheduled tasks live in `routes/console.php` and dispatch queued jobs (never
inline). They are driven by **one** entry:

```cron
* * * * * cd /var/www/html/eschoolplus && php artisan schedule:run >> /dev/null 2>&1
```

For platforms without OS cron, `POST /system/cron/run` (token-guarded by
`SYSTEM_CRON_TOKEN`, rate-limited, CSRF-exempt) runs `schedule:run`. There is no
public/unauthenticated cron.

**Files:** `PlatformJob`, `Jobs/HeartbeatJob` (the Slice 0 sample),
`App\Http\Middleware\VerifySystemCronToken`, `App\Http\Controllers\System\SystemCronController`.
