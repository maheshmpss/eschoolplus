<?php

declare(strict_types=1);

namespace App\Support\Notifications\Channels;

use App\Support\Notifications\Channels as ChannelNames;
use App\Support\Notifications\Contracts\NotificationChannel;
use App\Support\Notifications\DataObjects\DeliveryResult;
use App\Support\Notifications\DataObjects\NotificationMessage;

/**
 * The in-app inbox channel. The dispatch row persisted by the dispatcher IS the
 * delivered notification, so this channel simply confirms delivery; the user's
 * inbox is a query over notification_dispatches where channel = database.
 */
final class DatabaseChannel implements NotificationChannel
{
    public function name(): string
    {
        return ChannelNames::DATABASE;
    }

    public function send(NotificationMessage $message): DeliveryResult
    {
        return DeliveryResult::sent(meta: ['driver' => 'database']);
    }
}
