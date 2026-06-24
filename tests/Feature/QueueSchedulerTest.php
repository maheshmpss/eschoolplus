<?php

declare(strict_types=1);

use App\Support\Queue\Jobs\HeartbeatJob;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

it('registers the heartbeat on the scheduler', function () {
    $events = app(Schedule::class)->events();

    expect(collect($events)->contains(fn ($e) => $e->description === 'platform-heartbeat'))->toBeTrue();
});

it('runs the sample job and records the heartbeat', function () {
    (new HeartbeatJob('test'))->handle();

    expect(Cache::get(HeartbeatJob::CACHE_KEY))->not->toBeNull();
});

it('rejects the cron endpoint without the system token', function () {
    config()->set('platform.system_cron.token', 'the-secret');

    $this->postJson('/system/cron/run')->assertForbidden();
    $this->postJson('/system/cron/run', [], ['Authorization' => 'Bearer wrong'])->assertForbidden();
});

it('runs the scheduler through the authenticated cron endpoint', function () {
    config()->set('platform.system_cron.token', 'the-secret');

    $this->postJson('/system/cron/run', [], ['Authorization' => 'Bearer the-secret'])
        ->assertOk()
        ->assertJson(['status' => 'ok']);
});

it('dispatches the heartbeat when the scheduler runs', function () {
    config()->set('platform.system_cron.token', 'the-secret');
    Cache::forget(HeartbeatJob::CACHE_KEY);

    $this->postJson('/system/cron/run', [], ['Authorization' => 'Bearer the-secret'])->assertOk();

    // QUEUE_CONNECTION=sync → the scheduled job ran inline and left its mark.
    expect(Cache::get(HeartbeatJob::CACHE_KEY))->not->toBeNull();
});
