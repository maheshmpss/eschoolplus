<?php

declare(strict_types=1);

namespace App\Support\Integrations\Fcm;

use App\Support\Notifications\DataObjects\DeliveryResult;

/**
 * Swappable FCM push port. Crucially decoupled from the request path: in the
 * legacy system a homework save failed if FCM failed; here every push is a
 * queued send behind this interface, so provider errors never block a save.
 */
interface FcmSender
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function send(string $deviceToken, string $title, string $body, array $data = []): DeliveryResult;
}
