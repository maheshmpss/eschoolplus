<?php

declare(strict_types=1);

namespace App\Support\Audit\Listeners;

use App\Providers\PlatformServiceProvider;
use App\Support\Audit\Models\AuthEvent;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Request;

/**
 * Captures authentication events into the structured `auth_events` table.
 * Registered as an event subscriber in {@see PlatformServiceProvider}.
 */
class AuthEventSubscriber
{
    public function handleLogin(Login $event): void
    {
        $this->write(AuthEvent::LOGIN, $event->user->getAuthIdentifier(), null, $event->guard);
    }

    public function handleLogout(Logout $event): void
    {
        $this->write(AuthEvent::LOGOUT, $event->user->getAuthIdentifier(), null, $event->guard);
    }

    public function handleFailed(Failed $event): void
    {
        $this->write(
            AuthEvent::FAILED,
            $event->user?->getAuthIdentifier(),
            $event->credentials['email'] ?? $event->credentials['username'] ?? null,
            $event->guard,
        );
    }

    public function handleLockout(Lockout $event): void
    {
        $this->write(
            AuthEvent::LOCKOUT,
            null,
            $event->request->input('email') ?? $event->request->input('username'),
            null,
        );
    }

    public function handlePasswordReset(PasswordReset $event): void
    {
        $this->write(AuthEvent::PASSWORD_RESET, $event->user->getAuthIdentifier(), null, null);
    }

    private function write(string $type, mixed $userId, ?string $emailAttempted, ?string $guard): void
    {
        AuthEvent::create([
            'user_id' => $userId,
            'email_attempted' => $emailAttempted,
            'event_type' => $type,
            'guard' => $guard,
            'ip_address' => $this->safe(fn () => Request::ip()),
            'user_agent' => $this->safe(fn () => substr((string) Request::userAgent(), 0, 512)),
        ]);
    }

    private function safe(callable $resolver): ?string
    {
        try {
            $value = $resolver();

            return $value === null ? null : (string) $value;
        } catch (\Throwable) {
            return null;
        }
    }

    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'handleLogin',
            Logout::class => 'handleLogout',
            Failed::class => 'handleFailed',
            Lockout::class => 'handleLockout',
            PasswordReset::class => 'handlePasswordReset',
        ];
    }
}
