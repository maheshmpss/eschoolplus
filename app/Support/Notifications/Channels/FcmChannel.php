<?php

declare(strict_types=1);

namespace App\Support\Notifications\Channels;

use App\Support\Integrations\Fcm\FcmSender;
use App\Support\Notifications\Channels as ChannelNames;
use App\Support\Notifications\Contracts\NotificationChannel;
use App\Support\Notifications\DataObjects\DeliveryResult;
use App\Support\Notifications\DataObjects\NotificationMessage;

final class FcmChannel implements NotificationChannel
{
    public function __construct(private readonly FcmSender $sender) {}

    public function name(): string
    {
        return ChannelNames::FCM;
    }

    public function send(NotificationMessage $message): DeliveryResult
    {
        return $this->sender->send(
            $message->recipient,
            (string) $message->subject,
            (string) $message->body,
            $message->data,
        );
    }
}
