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
    <div class="flex min-h-full flex-col items-center justify-center px-4 py-12">
        <div class="mb-6 text-center">
            <div class="text-2xl font-semibold tracking-tight text-brand-600">{{ config('app.name') }}</div>
            <p class="mt-1 text-sm text-ink-muted">School ERP platform</p>
        </div>
        {{ $slot }}
    </div>
</body>
</html>
