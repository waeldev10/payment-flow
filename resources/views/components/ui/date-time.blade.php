@props(['id' => 'date-time-popover', 'compact' => false])

@php
    $now = now()->locale('ar');
    $date = $now->translatedFormat('l، j F Y');
    $time = $now->translatedFormat('g:i A');
@endphp

<div
    x-data="dashboardDateTime(@js($date), @js($time), @js(config('app.timezone')))"
    x-init="start()"
    @keydown.escape.window="open = false"
    @click.outside="open = false"
    class="relative"
>
    <button
        type="button"
        @click="open = !open"
        @class([
            'grid place-items-center border border-border bg-surface text-muted-foreground transition-colors hover:bg-muted hover:text-foreground',
            'h-9 w-9 rounded-lg' => $compact,
            'h-10 w-10 rounded-xl' => ! $compact,
        ])
        aria-label="عرض تاريخ اليوم والوقت"
        aria-haspopup="dialog"
        :aria-expanded="open ? 'true' : 'false'"
        aria-controls="{{ $id }}"
    >
        <x-icon name="calendar" class="h-[18px] w-[18px]" />
    </button>

    <div
        x-show="open"
        x-cloak
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 -translate-y-1"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 -translate-y-1"
        id="{{ $id }}"
        role="dialog"
        aria-label="تفاصيل التاريخ"
        class="dropdown-surface absolute end-0 top-full z-50 mt-2 w-64 rounded-2xl bg-surface p-4"
    >
        <div class="flex items-start gap-3">
            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary" aria-hidden="true">
                <x-icon name="calendar-days" class="h-5 w-5" />
            </span>
            <div class="min-w-0">
                <p class="text-[11px] font-medium text-muted-foreground">تاريخ اليوم</p>
                <p x-text="date" class="mt-0.5 text-sm font-bold leading-6 text-foreground">{{ $date }}</p>
            </div>
        </div>

        <div class="mt-3 flex items-center justify-between gap-3 rounded-xl border border-border bg-background/60 px-3 py-2">
            <span class="flex items-center gap-1.5 text-[11px] text-muted-foreground">
                <x-icon name="clock" class="h-3.5 w-3.5 text-sidebar-accent" />
                الوقت الحالي
            </span>
            <span x-text="time" class="text-xs font-semibold text-foreground">{{ $time }}</span>
        </div>
    </div>
</div>
