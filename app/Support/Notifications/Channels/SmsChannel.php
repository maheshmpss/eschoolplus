<?php

declare(strict_types=1);

namespace App\Support\Notifications\Channels;

use App\Support\Integrations\Sms\SmsGateway;
use App\Support\Notifications\Channels as ChannelNames;
use App\Support\Notifications\Contracts\NotificationChannel;
use App\Support\Notifications\DataObjects\DeliveryResult;
use App\Support\Notifications\DataObjects\NotificationMessage;

final class SmsChannel implements NotificationChannel
{
    public function __construct(private readonly SmsGateway $gateway) {}

    public function name(): string
    {
        return ChannelNames::SMS;
    }

    public function send(NotificationMessage $message): DeliveryResult
    {
        return $this->gateway->send($message->recipient, (string) $message->body);
    }
}
