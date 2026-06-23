<?php

declare(strict_types=1);

namespace App\Support\Integrations\Fcm;

use App\Support\Notifications\DataObjects\DeliveryResult;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * No-op FCM sender for Slice 0. Logs and returns a synthetic id.
 */
final class StubFcmSender implements FcmSender
{
    public function send(string $deviceToken, string $title, string $body, array $data = []): DeliveryResult
    {
        $id = 'stub-fcm-'.Str::random(12);

        Log::channel('structured')->info('integration.fcm.stub.sent', [
            'token' => Str::limit($deviceToken, 12),
            'provider_message_id' => $id,
            'title' => $title,
        ]);

        return DeliveryResult::sent($id, ['driver' => 'stub']);
    }
}
