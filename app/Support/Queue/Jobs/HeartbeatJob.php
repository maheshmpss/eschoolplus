<?php

declare(strict_types=1);

namespace App\Support\Queue\Jobs;

use App\Support\Queue\PlatformJob;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * The Slice 0 sample queued job. The scheduler dispatches it on a fixed cadence
 * (see routes/console.php) to prove the end-to-end path: authenticated cron →
 * scheduler → queue → worker. It records the last run so observability and the
 * acceptance test can confirm it executed.
 */
final class HeartbeatJob extends PlatformJob
{
    public const CACHE_KEY = 'platform:heartbeat:last_run';

    public function __construct(public readonly string $source = 'scheduler') {}

    protected function idempotencyPayload(): array
    {
        // One heartbeat per source per minute is the unit of work.
        return ['source' => $this->source, 'minute' => Carbon::now()->format('Y-m-d H:i')];
    }

    public function handle(): void
    {
        $this->onlyOnce(function (): void {
            $now = Carbon::now()->toIso8601String();

            Cache::forever(self::CACHE_KEY, $now);

            Log::channel('structured')->info('platform.heartbeat', [
                'source' => $this->source,
                'ran_at' => $now,
            ]);
        }, ttlSeconds: 120);
    }
}
