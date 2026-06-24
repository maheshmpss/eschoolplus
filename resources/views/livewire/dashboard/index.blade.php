<div class="space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-ink">Platform dashboard</h1>
        <p class="text-sm text-ink-muted">Slice 0 foundation — shared primitives are live.</p>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <x-ui.card title="Current academic year">
            <p class="text-2xl font-semibold text-brand-600">{{ $currentYear?->label ?? '—' }}</p>
            <p class="mt-1 text-sm text-ink-muted">Single source of truth</p>
        </x-ui.card>

        <x-ui.card title="Your roles">
            <div class="flex flex-wrap gap-2">
                @forelse ($roles as $role)
                    <span class="rounded-full bg-brand-50 px-3 py-1 text-sm font-medium text-brand-700">{{ $role }}</span>
                @empty
                    <span class="text-sm text-ink-muted">No roles assigned</span>
                @endforelse
            </div>
        </x-ui.card>

        <x-ui.card title="Scheduler heartbeat">
            <p class="text-sm {{ $lastHeartbeat ? 'text-success' : 'text-ink-muted' }}">
                {{ $lastHeartbeat ? 'Last run: '.$lastHeartbeat : 'No heartbeat yet — run the scheduler' }}
            </p>
            <p class="mt-1 text-xs text-ink-muted">cron → scheduler → queue → worker</p>
        </x-ui.card>
    </div>

    <x-ui.card title="Platform primitives (Slice 0)">
        <ul class="grid gap-2 text-sm text-ink-muted sm:grid-cols-2 lg:grid-cols-3">
            <li>✓ Tenancy &amp; academic-year scoping</li>
            <li>✓ RBAC (deny-by-default)</li>
            <li>✓ Structured audit + auth events</li>
            <li>✓ Transaction-safe sequences</li>
            <li>✓ Money value object</li>
            <li>✓ Notification dispatcher (stubs)</li>
            <li>✓ Queue + scheduler (one cron)</li>
            <li>✓ ETL harness + profiler</li>
        </ul>
    </x-ui.card>
</div>
