<?php

declare(strict_types=1);

namespace App\Support\Notifications;

use App\Support\Notifications\DataObjects\NotificationMessage;
use App\Support\Notifications\Jobs\SendNotificationJob;
use App\Support\Notifications\Models\NotificationDispatch;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * The single entry point for sending notifications. Domain code calls
 * {@see send()} with a channel-agnostic message; the dispatcher persists it,
 * stamps tenant context, and queues delivery. Nothing is ever sent inline.
 */
final class NotificationDispatcher
{
    public function __construct(
        private readonly ChannelRegistry $channels,
        private readonly TenantContext $context,
    ) {}

    public function send(NotificationMessage $message): NotificationDispatch
    {
        if (! $this->channels->has($message->channel)) {
            throw new InvalidArgumentException("Unknown notification channel: {$message->channel}");
        }

        $dispatch = NotificationDispatch::create([
            'channel' => $message->channel,
            'recipient' => $message->recipient,
            'template' => $message->template,
            'subject' => $message->subject,
            'body' => $message->body,
            'data' => $message->data,
            'status' => NotificationDispatch::STATUS_QUEUED,
            'notifiable_type' => $message->notifiable?->getMorphClass(),
            'notifiable_id' => $message->notifiable?->getKey(),
            'school_id' => $this->context->schoolId(),
            'academic_year_id' => $this->context->academicYearId(),
            'queued_at' => Carbon::now(),
        ]);

        // Every send is a queued job (invariant B.1#7) with retry/backoff.
        SendNotificationJob::dispatch($dispatch->id);

        return $dispatch;
    }
}
