<?php

declare(strict_types=1);

use App\Support\Notifications\ChannelRegistry;
use App\Support\Notifications\Channels;
use App\Support\Notifications\DataObjects\NotificationMessage;
use App\Support\Notifications\Jobs\SendNotificationJob;
use App\Support\Notifications\Models\NotificationDispatch;
use App\Support\Notifications\NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

it('queues every send rather than delivering inline', function () {
    Queue::fake();

    app(NotificationDispatcher::class)->send(new NotificationMessage(
        channel: Channels::SMS,
        recipient: '+919999999999',
        body: 'Hello',
    ));

    Queue::assertPushed(SendNotificationJob::class);

    $row = NotificationDispatch::first();
    expect($row->status)->toBe(NotificationDispatch::STATUS_QUEUED)
        ->and($row->channel)->toBe(Channels::SMS);
});

it('delivers through the stub SMS adapter and captures the provider id', function () {
    // QUEUE_CONNECTION=sync in tests: the queued job runs through the real path.
    $dispatch = app(NotificationDispatcher::class)->send(new NotificationMessage(
        channel: Channels::SMS,
        recipient: '+919999999999',
        body: 'Your receipt is ready',
    ));

    $dispatch->refresh();

    expect($dispatch->status)->toBe(NotificationDispatch::STATUS_SENT)
        ->and($dispatch->provider_message_id)->toStartWith('stub-sms-')
        ->and($dispatch->sent_at)->not->toBeNull();
});

it('supports the in-app database channel as an inbox row', function () {
    $dispatch = app(NotificationDispatcher::class)->send(new NotificationMessage(
        channel: Channels::DATABASE,
        recipient: '42',
        subject: 'Welcome',
        body: 'Your account is ready',
    ));

    expect($dispatch->refresh()->status)->toBe(NotificationDispatch::STATUS_SENT);
});

it('rejects an unknown channel', function () {
    app(NotificationDispatcher::class)->send(new NotificationMessage(channel: 'pigeon', recipient: 'x'));
})->throws(InvalidArgumentException::class);

it('is idempotent: replaying the send job does not re-deliver', function () {
    $dispatch = app(NotificationDispatcher::class)->send(new NotificationMessage(
        channel: Channels::FCM,
        recipient: 'device-token',
        subject: 'Homework',
        body: 'New homework posted',
    ));

    $sentAt = $dispatch->refresh()->sent_at;

    // Re-run the same job; an already-sent dispatch is left untouched.
    (new SendNotificationJob($dispatch->id))->handle(app(ChannelRegistry::class));

    expect($dispatch->refresh()->sent_at->equalTo($sentAt))->toBeTrue();
});
