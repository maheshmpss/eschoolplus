<?php

declare(strict_types=1);

namespace App\Domain\Identity\Auth\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Thrown when API credentials do not authenticate (unknown user, wrong password,
 * or inactive account). Renders a uniform 401 so the response never reveals
 * which of those it was (no user-enumeration).
 */
final class InvalidCredentialsException extends RuntimeException
{
    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => 'Invalid credentials.'], 401);
    }
}
