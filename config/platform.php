<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Seeded super-admin
    |--------------------------------------------------------------------------
    | Credentials for the bootstrap super-admin. Real environments MUST supply
    | these via env/secrets — never rely on the local placeholder password.
    */
    'super_admin' => [
        'email' => env('SUPER_ADMIN_EMAIL', 'superadmin@eschoolplus.test'),
        'password' => env('SUPER_ADMIN_PASSWORD', 'password'),
    ],

    /*
    |--------------------------------------------------------------------------
    | System cron
    |--------------------------------------------------------------------------
    | The single authenticated entry point that drives the framework scheduler
    | (invariant B.1#8 — no public/unauthenticated cron). The OS crontab posts
    | to /system/cron/run once a minute carrying this bearer token.
    */
    'system_cron' => [
        'token' => env('SYSTEM_CRON_TOKEN'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Notification channel drivers
    |--------------------------------------------------------------------------
    | Slice 0 ships stub adapters only; real providers are wired behind the same
    | interfaces in later slices without touching domain code.
    */
    'notifications' => [
        'sms' => env('NOTIFICATION_SMS_DRIVER', 'stub'),
        'fcm' => env('NOTIFICATION_FCM_DRIVER', 'stub'),
    ],

];
