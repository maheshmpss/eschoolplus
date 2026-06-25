<?php

declare(strict_types=1);

namespace App\Domain\Identity\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Per-(username, ip) login lockout (B.5 / S-1). After `max_attempts` failures the
 * pair is locked for `lockout_seconds`; the lockout fires Laravel's `Lockout`
 * event (captured into `auth_events`) and surfaces as HTTP 429 with a
 * `Retry-After` header. Keyed by username **and** IP so one user's failures
 * cannot lock out everyone from a shared NAT, nor can one IP brute-force many
 * usernames without each pair tripping independently.
 */
final class LoginThrottle
{
    public function maxAttempts(): int
    {
        return (int) config('auth.api.max_attempts', 5);
    }

    private function decaySeconds(): int
    {
        return (int) config('auth.api.lockout_seconds', 60);
    }

    private function key(string $credential, string $ip): string
    {
        return 'login:'.sha1(mb_strtolower(trim($credential)).'|'.$ip);
    }

    /**
     * Throw (429) if this credential/ip is already locked out. Fires the Lockout
     * event so the block is recorded as a structured auth event.
     */
    public function ensureNotLocked(Request $request, string $credential, string $ip): void
    {
        if (! RateLimiter::tooManyAttempts($this->key($credential, $ip), $this->maxAttempts())) {
            return;
        }

        event(new Lockout($request));

        $seconds = RateLimiter::availableIn($this->key($credential, $ip));

        throw new ThrottleRequestsException(
            "Too many login attempts. Retry in {$seconds} seconds.",
            null,
            ['Retry-After' => (string) $seconds],
        );
    }

    /** Record one failed attempt against the credential/ip pair. */
    public function recordFailure(string $credential, string $ip): void
    {
        RateLimiter::hit($this->key($credential, $ip), $this->decaySeconds());
    }

    /** Clear the counter after a successful login. */
    public function clear(string $credential, string $ip): void
    {
        RateLimiter::clear($this->key($credential, $ip));
    }
}
