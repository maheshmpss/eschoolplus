# Integrations (provider adapters)

External providers sit behind adapter interfaces so no domain service ever
references a provider SDK directly (Architecture gate). The notification channels
delegate here.

| Port | Interface | Slice 0 binding | Real binding (later) |
| --- | --- | --- | --- |
| SMS | `Sms\SmsGateway` | `Sms\StubSmsGateway` | the school's SMS gateway |
| FCM | `Fcm\FcmSender` | `Fcm\StubFcmSender` | Firebase Cloud Messaging |

Bindings are chosen in `PlatformServiceProvider` from `config('platform.notifications')`,
so swapping a stub for a real provider is a config + one-line binding change —
domain code is untouched. Provider credentials come from `.env`/secrets, never
source (closes legacy S-5/S-9).

Stubs "deliver" by logging to the `structured` channel and returning a synthetic
provider id, so the whole notification path is exercisable without any secret.
