<?php

declare(strict_types=1);

use App\Domain\Students\StudentsServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\PlatformServiceProvider;

return [
    AppServiceProvider::class,
    PlatformServiceProvider::class,
    StudentsServiceProvider::class,
];
