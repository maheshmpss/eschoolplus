<?php

declare(strict_types=1);

namespace App\Support\Notifications\Channels;

use App\Support\Notifications\Channels as ChannelNames;
use App\Support\Notifications\Contracts\NotificationChannel;
use App\Support\Notifications\DataObjects\DeliveryResult;
use App\Support\Notifications\DataObjects\NotificationMessage;
use Illuminate\Contracts\Mail\Mailer;

/**
 * Sends through Laravel's configured mailer. In Slice 0 the mailer is the `log`
 * driver (and `array` in tests), so no real SMTP credentials are required — the
 * provider is swapped via config, never code.
 */
final class MailChannel implements NotificationChannel
{
    public function __construct(private readonly Mailer $mailer) {}

    public function name(): string
    {
        return ChannelNames::MAIL;
    }

    public function send(NotificationMessage $message): DeliveryResult
    {
        $this->mailer->raw((string) $message->body, function ($mail) use ($message): void {
            $mail->to($message->recipient);
            if ($message->subject !== null) {
                $mail->subject($message->subject);
            }
        });

        return DeliveryResult::sent(meta: ['driver' => config('mail.default')]);
    }
}
