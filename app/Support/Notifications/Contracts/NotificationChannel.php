<?php

declare(strict_types=1);

namespace App\Support\Notifications\Contracts;

use App\Support\Notifications\DataObjects\DeliveryResult;
use App\Support\Notifications\DataObjects\NotificationMessage;

/**
 * A delivery channel (mail, sms, fcm, database). Channels delegate the actual
 * provider call to a swappable adapter in Support\Integrations, so the provider
 * can change without touching the dispatcher or any domain code.
 */
interface NotificationChannel
{
    public function name(): string;

    public function send(NotificationMessage $message): DeliveryResult;
}
