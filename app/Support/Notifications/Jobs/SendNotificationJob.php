<?php

declare(strict_types=1);

namespace App\Support\Notifications\Jobs;

use App\Support\Notifications\ChannelRegistry;
use App\Support\Notifications\DataObjects\NotificationMessage;
use App\Support\Notifications\Models\NotificationDispatch;
use App\Support\Queue\PlatformJob;
use Illuminate\Support\Carbon;

/**
 * Delivers a single persisted notification through its channel. Queued, so no
 * send ever runs in the request path (invariant B.1#7). Idempotent: a row
 * already marked sent is left untouched, so a retry cannot double-deliver from
 * this job's perspective.
 */
final class SendNotificationJob extends PlatformJob
{
    public function __construct(public readonly int $dispatchId) {}

    protected function idempotencyPayload(): array
    {
        return ['dispatch_id' => $this->dispatchId];
    }

    public function handle(ChannelRegistry $channels): void
    {
        $dispatch = NotificationDispatch::find($this->dispatchId);

        if ($dispatch === null || $dispatch->status === NotificationDispatch::STATUS_SENT) {
            return;
        }

        $message = new NotificationMessage(
            channel: $dispatch->channel,
            recipient: $dispatch->recipient,
            subject: $dispatch->subject,
            body: $dispatch->body,
            template: $dispatch->template,
            data: $dispatch->data ?? [],
        );

        $result = $channels->get($dispatch->channel)->send($message);

        if ($result->delivered) {
            $dispatch->update([
                'status' => NotificationDispatch::STATUS_SENT,
                'provider_message_id' => $result->providerMessageId,
                'sent_at' => Carbon::now(),
                'error' => null,
            ]);

            return;
        }

        $dispatch->update([
            'status' => NotificationDispatch::STATUS_FAILED,
            'error' => $result->error,
        ]);

        // Surface to the retry/backoff machinery so transient provider failures
        // are retried per the PlatformJob conventions.
        throw new \RuntimeException("Notification delivery failed: {$result->error}");
    }
}
