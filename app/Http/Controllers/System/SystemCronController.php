<?php

declare(strict_types=1);

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

/**
 * The one authenticated endpoint that drives the framework scheduler. Intended
 * for platforms where an OS crontab calls it once a minute; on a normal server
 * the crontab runs `php artisan schedule:run` directly (see README). Either way
 * there is exactly one cron entry and it is authenticated.
 */
final class SystemCronController extends Controller
{
    public function run(): JsonResponse
    {
        Artisan::call('schedule:run');

        Log::channel('structured')->info('platform.cron.tick', [
            'output' => trim(Artisan::output()),
        ]);

        return response()->json(['status' => 'ok']);
    }
}
