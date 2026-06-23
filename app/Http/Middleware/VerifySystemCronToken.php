<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the single system-cron entry point. The OS crontab posts to
 * /system/cron/run carrying a bearer token; any request without the exact token
 * is rejected. This is the authenticated replacement for the legacy
 * unauthenticated, web-accessible cron URL (invariant B.1#8 / S-4).
 */
final class VerifySystemCronToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('platform.system_cron.token');
        $provided = (string) ($request->bearerToken() ?? $request->header('X-Cron-Token', ''));

        if ($expected === '' || ! hash_equals($expected, $provided)) {
            abort(Response::HTTP_FORBIDDEN, 'Invalid system cron token.');
        }

        return $next($request);
    }
}
