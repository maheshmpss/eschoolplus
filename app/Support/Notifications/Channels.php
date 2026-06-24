<?php

declare(strict_types=1);

namespace App\Support\Notifications;

/**
 * The notification channel vocabulary. Each maps to a
 * {@see Contracts\NotificationChannel} implementation in the channel registry.
 */
final class Channels
{
    public const MAIL = 'mail';

    public const SMS = 'sms';

    public const FCM = 'fcm';

    public const DATABASE = 'database';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::MAIL, self::SMS, self::FCM, self::DATABASE];
    }
}
