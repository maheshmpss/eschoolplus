# Notification dispatcher

One dispatcher, four channels behind interfaces (`mail`, `sms`, `fcm`,
`database`). **Every send is a queued job** with retry/backoff and delivery-status
capture (B.1#7) — nothing sends in the request path, so an FCM/SMS outage never
blocks a save (the legacy homework-save-fails-on-FCM bug, designed out).

## Usage

```php
use App\Support\Notifications\{NotificationDispatcher, Channels};
use App\Support\Notifications\DataObjects\NotificationMessage;

app(NotificationDispatcher::class)->send(new NotificationMessage(
    channel: Channels::SMS,
    recipient: '+9199...',
    body: 'Your receipt REC-000001 is ready',
));
```

The dispatcher persists a `notification_dispatches` row (status `queued`) and
queues `SendNotificationJob`, which resolves the channel, delivers, and records
`sent`/`failed` + provider id. The `database` channel row *is* the in-app inbox.

## Adapters

Providers are swappable adapters in `App\Support\Integrations` (SMS, FCM). Slice 0
binds **stubs** (`StubSmsGateway`, `StubFcmSender`); real providers are wired via
config later with credentials from `.env`/secrets — never in source.

**Files:** `NotificationDispatcher`, `ChannelRegistry`, `Channels/*`,
`Jobs/SendNotificationJob`, `Contracts/NotificationChannel`, `Models/NotificationDispatch`.
