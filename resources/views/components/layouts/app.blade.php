<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full bg-surface-muted text-ink antialiased">
    <div class="min-h-full">
        <header class="border-b border-slate-200 bg-surface">
            <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-3">
                <div class="flex items-center gap-6">
                    <a href="{{ route('dashboard') }}" class="text-lg font-semibold tracking-tight text-brand-600">
                        {{ config('app.name') }}
                    </a>
                    {{-- Navigation derived from permissions, never hard-coded visibility (B.1#2). --}}
                    <nav class="flex items-center gap-4 text-sm">
                        <a href="{{ route('dashboard') }}" class="text-ink-muted hover:text-ink">Dashboard</a>
                        @can(\App\Support\Rbac\Permissions::AUDIT_VIEW)
                            <span class="text-ink-muted/60" title="Audit log (Slice 1 UI)">Audit</span>
                        @endcan
                        @if (auth()->user()?->isSuperAdmin())
                            <a href="{{ url('/horizon') }}" class="text-ink-muted hover:text-ink">Horizon</a>
                        @endif
                    </nav>
                </div>
                <div class="flex items-center gap-3 text-sm">
                    <span class="text-ink-muted">{{ auth()->user()?->name }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rounded-md bg-slate-100 px-3 py-1.5 font-medium text-ink hover:bg-slate-200">
                            Sign out
                        </button>
                    </form>
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-7xl px-4 py-8">
            {{ $slot }}
        </main>
    </div>
</body>
</html>
