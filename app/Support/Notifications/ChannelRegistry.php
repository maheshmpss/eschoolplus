<?php

declare(strict_types=1);

namespace App\Support\Notifications;

use App\Support\Notifications\Contracts\NotificationChannel;
use InvalidArgumentException;

/**
 * Resolves a channel name to its {@see NotificationChannel} implementation.
 * Populated in the PlatformServiceProvider so adding a channel is a one-line
 * registration, not a change to the dispatcher.
 */
final class ChannelRegistry
{
    /** @var array<string, NotificationChannel> */
    private array $channels = [];

    public function register(NotificationChannel $channel): void
    {
        $this->channels[$channel->name()] = $channel;
    }

    public function get(string $name): NotificationChannel
    {
        return $this->channels[$name]
            ?? throw new InvalidArgumentException("Unknown notification channel: {$name}");
    }

    public function has(string $name): bool
    {
        return isset($this->channels[$name]);
    }
}
