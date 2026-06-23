<?php

declare(strict_types=1);

use App\Support\Queue\Jobs\HeartbeatJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled work
|--------------------------------------------------------------------------
| Defined once here and driven by the single authenticated system cron
| (invariant B.1#8). Every scheduled task dispatches a queued job rather than
| doing work inline, and uses withoutOverlapping so a slow run never stacks.
*/

// Slice 0 sample job — proves cron → scheduler → queue → worker end to end.
Schedule::job(new HeartbeatJob('scheduler'))
    ->everyMinute()
    ->withoutOverlapping()
    ->name('platform-heartbeat');
