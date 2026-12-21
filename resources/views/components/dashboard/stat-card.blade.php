@props([
    'title',
    'value',
    'icon' => 'activity',
    'trend' => null,
    'trendTone' => 'success',
    'hint' => null,
])

@php
    $trendIsNegative = $trend !== null && (str_starts_with($trend, '-') || str_starts_with($trend, '−'));

    $trendTones = [
        'success' => 'bg-success/10 text-success',
        'danger' => 'bg-destructive/10 text-destructive',
        'warning' => 'bg-warning/10 text-warning',
        'info' => 'bg-info/10 text-info',
        'neutral' => 'bg-muted text-muted-foreground',
    ];
@endphp

<div {{ $attributes->merge(['class' => 'rounded-2xl border border-border bg-surface p-5']) }}>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-xs font-medium text-muted-foreground">{{ $title }}</p>
            <p class="mt-2 text-2xl font-bold tracking-tight text-foreground">{{ $value }}</p>
        </div>

        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary" aria-hidden="true">
            <x-icon :name="$icon" class="h-5 w-5" />
        </span>
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-2 text-[11px]">
        @if ($trend)
            <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 font-semibold {{ $trendTones[$trendTone] ?? $trendTones['neutral'] }}">
                <x-icon :name="$trendIsNegative ? 'trending-down' : 'trending-up'" class="h-3 w-3" />
                {{ $trend }}
            </span>
        @endif

        @if ($hint)
            <span class="text-muted-foreground">{{ $hint }}</span>
        @endif
    </div>
</div>
