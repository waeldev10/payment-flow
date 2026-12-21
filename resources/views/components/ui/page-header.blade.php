@props(['title'])

<div {{ $attributes->merge(['class' => 'flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between']) }}>
    <div class="min-w-0">
        <nav aria-label="مسار التنقل" class="flex flex-wrap items-center gap-1.5 text-[11px] font-medium leading-5 text-muted-foreground">
            <a href="{{ route('dashboard.index') }}" wire:navigate class="rounded transition-colors hover:text-foreground">الرئيسية</a>
            <x-icon name="chevron-left" class="h-3 w-3 shrink-0 text-muted-foreground/50" />
            <span aria-current="page" class="min-w-0 truncate text-muted-foreground/80">{{ $title }}</span>
        </nav>

        <h1 class="mt-1 text-xl font-bold tracking-tight text-foreground sm:text-2xl">{{ $title }}</h1>
    </div>

    @if (trim($slot) !== '')
        <div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>
    @endif
</div>
