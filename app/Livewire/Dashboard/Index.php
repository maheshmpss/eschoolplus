<?php

declare(strict_types=1);

namespace App\Livewire\Dashboard;

use App\Support\Queue\Jobs\HeartbeatJob;
use App\Support\Tenancy\Models\AcademicYear;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * The Slice 0 super-admin landing page. Surfaces platform health — the current
 * academic year (single source of truth), the actor's roles, and the last
 * scheduler heartbeat — to demonstrate the shell end to end.
 */
#[Layout('components.layouts.app')]
class Index extends Component
{
    public function render()
    {
        return view('livewire.dashboard.index', [
            'currentYear' => AcademicYear::current(),
            'roles' => auth()->user()->getRoleNames(),
            'lastHeartbeat' => Cache::get(HeartbeatJob::CACHE_KEY),
        ]);
    }
}
