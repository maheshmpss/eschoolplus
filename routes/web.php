<?php

declare(strict_types=1);

use App\Http\Controllers\System\SystemCronController;
use App\Livewire\Auth\Login;
use App\Livewire\Dashboard\Index as Dashboard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Root sends authenticated users to their dashboard and guests to login;
// there is no public landing/welcome page.
Route::get('/', fn () => redirect()->route(Auth::check() ? 'dashboard' : 'login'))->name('home');

/*
| Authentication (session). CSRF is on for these web routes.
*/
Route::middleware('guest')->group(function (): void {
    Route::get('/login', Login::class)->name('login');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/dashboard', Dashboard::class)->name('dashboard');

    Route::post('/logout', function () {
        auth()->guard('web')->logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');
});

/*
| The single authenticated system-cron entry point (invariant B.1#8). Token-
| guarded and rate-limited; CSRF-exempt because it is a machine endpoint
| (see bootstrap/app.php). Prefer the OS crontab driving `schedule:run`
| directly; this endpoint exists for platforms without OS cron.
*/
Route::post('/system/cron/run', [SystemCronController::class, 'run'])
    ->middleware(['system-cron', 'throttle:cron'])
    ->name('system.cron.run');
