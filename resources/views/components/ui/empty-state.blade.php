@props([
    'icon' => 'inbox',
    'title' => 'لا توجد بيانات',
    'description' => null,
])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center rounded-2xl border border-dashed border-border bg-surface/60 px-6 py-10 text-center']) }}>
    <span class="grid h-12 w-12 place-items-center rounded-2xl bg-primary/10 text-primary" aria-hidden="true">
        <x-icon :name="$icon" class="h-6 w-6" />
    </span>

    <h3 class="mt-4 text-sm font-semibold text-foreground">{{ $title }}</h3>

    @if ($description)
        <p class="mt-1 max-w-sm text-xs leading-6 text-muted-foreground">{{ $description }}</p>
    @endif

    @if (trim($slot) !== '')
        <div class="mt-4 flex flex-wrap items-center justify-center gap-2">{{ $slot }}</div>
    @endif
</div>
