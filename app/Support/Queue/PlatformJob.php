<?php

declare(strict_types=1);

namespace App\Support\Queue;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Base class for all queued work (invariant B.1#7 — "all slow/external work is
 * queued"). Encodes the platform job conventions so every job is consistent:
 *
 *  - retry-safe: bounded `tries` with exponential `backoff`;
 *  - dead-letter: exhausted jobs are logged structurally in `failed()`;
 *  - idempotent: `onlyOnce()` lets a handler guard side effects with a stable
 *    key so a retry (or a duplicated dispatch) cannot double-apply them.
 *
 * Subclasses implement {@see handle()} and define an {@see idempotencyKey()}.
 */
abstract class PlatformJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public int $maxExceptions = 2;

    /** @return list<int> seconds between retries */
    public function backoff(): array
    {
        return [10, 30, 60, 120];
    }

    /**
     * A stable key identifying this unit of work. Two dispatches representing
     * the same logical action must return the same key so {@see onlyOnce()}
     * can dedupe them. Default keys by class + serialised payload.
     */
    public function idempotencyKey(): string
    {
        return static::class.':'.md5(serialize($this->idempotencyPayload()));
    }

    /** @return array<string, mixed> */
    protected function idempotencyPayload(): array
    {
        return [];
    }

    /**
     * Run $callback at most once across all retries/duplicate dispatches for
     * this job's idempotency key. The marker is only set after the callback
     * succeeds, so a crash mid-flight still allows a clean retry.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T|null
     */
    protected function onlyOnce(callable $callback, int $ttlSeconds = 86400): mixed
    {
        $key = 'job:once:'.$this->idempotencyKey();

        if (Cache::has($key)) {
            return null;
        }

        $result = $callback();

        Cache::put($key, true, $ttlSeconds);

        return $result;
    }

    public function failed(Throwable $exception): void
    {
        Log::channel('structured')->error('queue.job.failed', [
            'job' => static::class,
            'idempotency_key' => $this->idempotencyKey(),
            'exception' => $exception::class,
            'message' => $exception->getMessage(),
        ]);
    }
}
