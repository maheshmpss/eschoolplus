<?php

declare(strict_types=1);

namespace App\Support\Integrations\Sms;

use App\Support\Notifications\DataObjects\DeliveryResult;

/**
 * Swappable SMS provider port. Slice 0 binds {@see StubSmsGateway}; a real
 * gateway (the legacy `sendsms.sandeshwala.com`, replaced) is wired here later
 * with credentials from config/secrets — never in source (closes S-5/S-9).
 */
interface SmsGateway
{
    public function send(string $phone, string $message): DeliveryResult;
}
