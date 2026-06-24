<?php

declare(strict_types=1);

namespace App\Support\Integrations\Sms;

use App\Support\Notifications\DataObjects\DeliveryResult;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * No-op SMS gateway for Slice 0. It "delivers" by logging and returning a
 * synthetic provider id, so the whole notification path is exercisable without
 * a real provider or any secret.
 */
final class StubSmsGateway implements SmsGateway
{
    public function send(string $phone, string $message): DeliveryResult
    {
        $id = 'stub-sms-'.Str::random(12);

        Log::channel('structured')->info('integration.sms.stub.sent', [
            'to' => $phone,
            'provider_message_id' => $id,
            'length' => strlen($message),
        ]);

        return DeliveryResult::sent($id, ['driver' => 'stub']);
    }
}
