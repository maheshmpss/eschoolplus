<?php

declare(strict_types=1);

namespace App\Domain\Identity\Auth;

use App\Domain\Identity\Auth\Exceptions\InvalidCredentialsException;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Issues per-device Sanctum tokens (B.5). One named token per device — a fresh
 * login or refresh on a device replaces that device's token, so a stolen token
 * is invalidated by the next legitimate login. Tokens carry an explicit expiry.
 *
 * Authentication is constant in shape regardless of *why* it failed (unknown
 * user / wrong password / inactive account) — all raise the same
 * {@see InvalidCredentialsException} (401) to avoid user enumeration — while a
 * structured `Failed` / `Login` event is always emitted for the audit trail.
 */
final class IssueDeviceToken
{
    private const GUARD = 'api';

    public function __construct(private readonly LoginThrottle $throttle) {}

    /**
     * Authenticate a credential (email or username) + password and issue a token
     * for the named device.
     *
     * @return array<string, mixed>
     *
     * @throws InvalidCredentialsException
     * @throws ThrottleRequestsException
     */
    public function issue(Request $request, string $credential, string $password, string $device): array
    {
        $ip = (string) $request->ip();

        $this->throttle->ensureNotLocked($request, $credential, $ip);

        // Resolve deterministically: an email-shaped credential matches the email
        // column, anything else the username column (avoids cross-column ambiguity).
        $field = filter_var($credential, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $user = User::query()->where($field, $credential)->first();

        if ($user === null || ! $user->is_active || ! Hash::check($password, (string) $user->password)) {
            event(new Failed(self::GUARD, $user, ['username' => $credential]));
            $this->throttle->recordFailure($credential, $ip);

            throw new InvalidCredentialsException;
        }

        $this->throttle->clear($credential, $ip);

        return $this->mint($user, $device, fireLogin: true);
    }

    /**
     * Issue a fresh token for the same device and revoke the presented one.
     *
     * @return array<string, mixed>
     */
    public function refresh(User $user, PersonalAccessToken $current): array
    {
        $device = (string) $current->name;
        $current->delete();

        return $this->mint($user, $device, fireLogin: false);
    }

    /**
     * @return array<string, mixed>
     */
    private function mint(User $user, string $device, bool $fireLogin): array
    {
        // One live token per device name.
        $user->tokens()->where('name', $device)->delete();

        $expiresAt = Carbon::now()->addMinutes((int) config('auth.api.token_ttl_minutes', 1440));
        $token = $user->createToken($device, ['*'], $expiresAt);

        if ($fireLogin) {
            event(new Login(self::GUARD, $user, false));
        }

        return [
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'roles' => $user->getRoleNames()->values(),
            ],
        ];
    }
}
