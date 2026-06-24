<?php

declare(strict_types=1);

namespace App\Support\Notifications\DataObjects;

use Illuminate\Database\Eloquent\Model;

/**
 * A channel-agnostic notification request. The dispatcher persists it and routes
 * it to the appropriate channel behind a queued job.
 */
final readonly class NotificationMessage
{
    /**
     * @param  string  $channel  one of Channels::* (mail|sms|fcm|database)
     * @param  string  $recipient  email / phone / device token / user id
     * @param  array<string, mixed>  $data  template/payload variables
     */
    public function __construct(
        public string $channel,
        public string $recipient,
        public ?string $subject = null,
        public ?string $body = null,
        public ?string $template = null,
        public array $data = [],
        public ?Model $notifiable = null,
    ) {}
}
