<?php

declare(strict_types=1);

use App\Domain\Identity\Auth\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

/*
| API v1 (B.5). Sanctum bearer tokens; versioned prefix; the login endpoint is
| coarse-throttled per IP (DoS) on top of the per-(username,ip) lockout in
| LoginThrottle. Authenticated routes require a valid, unexpired token.
*/

Route::prefix('v1')->group(function (): void {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('auth/refresh', [AuthController::class, 'refresh']);
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('auth/me', [AuthController::class, 'me']);
    });
});
