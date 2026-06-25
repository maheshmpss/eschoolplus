<?php

declare(strict_types=1);

use App\Http\Middleware\VerifySystemCronToken;
use App\Support\Tenancy\Middleware\BindTenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'system-cron' => VerifySystemCronToken::class,
        ]);

        // Bind the tenant + academic-year context on every web request, after
        // the session/auth middleware have resolved the user.
        $middleware->web(append: [
            BindTenantContext::class,
        ]);

        // The machine cron endpoint is token-authenticated and stateless, so it
        // is exempt from CSRF (it carries no session/cookie).
        $middleware->validateCsrfTokens(except: [
            'system/cron/run',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })
    ->booted(function (): void {
        RateLimiter::for('cron', fn () => Limit::perMinute(5));

        // Coarse per-IP DoS guard on login; the per-(username,ip) lockout that
        // fires the Lockout event lives in LoginThrottle.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(20)->by((string) $request->ip()));
    })
    ->create();
