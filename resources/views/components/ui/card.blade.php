@props(['title' => null])

<div {{ $attributes->merge(['class' => 'rounded-[var(--radius-card)] border border-slate-200 bg-surface p-6 shadow-sm']) }}>
    @if ($title)
        <h2 class="mb-4 text-base font-semibold text-ink">{{ $title }}</h2>
    @endif
    {{ $slot }}
</div>
