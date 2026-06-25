<?php

declare(strict_types=1);

namespace App\Domain\Identity\Auth\Http\Controllers;

use App\Domain\Identity\Auth\Http\Requests\LoginRequest;
use App\Domain\Identity\Auth\IssueDeviceToken;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The `/api/v1/auth` surface (B.5). Thin: validation lives in the Form Request,
 * issuance/lockout/event logic in {@see IssueDeviceToken} / LoginThrottle.
 */
final class AuthController extends Controller
{
    public function __construct(private readonly IssueDeviceToken $tokens) {}

    /** POST /api/v1/auth/login — issue a per-device token. */
    public function login(LoginRequest $request): JsonResponse
    {
        $payload = $this->tokens->issue(
            $request,
            (string) $request->string('credential'),
            (string) $request->string('password'),
            (string) $request->string('device_name'),
        );

        return new JsonResponse($payload, 201);
    }

    /** POST /api/v1/auth/refresh — rotate the presented token (same device). */
    public function refresh(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var PersonalAccessToken $current */
        $current = $user->currentAccessToken();

        return new JsonResponse($this->tokens->refresh($user, $current));
    }

    /** POST /api/v1/auth/logout — revoke the presented token. */
    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var PersonalAccessToken $current */
        $current = $user->currentAccessToken();
        $current->delete();

        event(new Logout('api', $user));

        return new JsonResponse(['message' => 'Logged out.']);
    }

    /** GET /api/v1/auth/me — the authenticated identity. */
    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return new JsonResponse([
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'school_id' => $user->school_id,
            'roles' => $user->getRoleNames()->values(),
        ]);
    }
}
