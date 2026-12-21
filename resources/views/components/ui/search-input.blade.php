@props([
    'name' => 'search',
    'placeholder' => 'بحث...',
    'value' => null,
])

<div class="relative">
    <span class="pointer-events-none absolute inset-y-0 start-3 grid place-items-center text-muted-foreground" aria-hidden="true">
        <x-icon name="search" class="h-4 w-4" />
    </span>

    <input
        type="search"
        name="{{ $name }}"
        value="{{ $value }}"
        placeholder="{{ $placeholder }}"
        {{ $attributes->merge([
            'class' => 'h-10 w-full rounded-xl border border-input bg-surface pe-3 ps-10 text-sm text-foreground placeholder:text-muted-foreground/70 transition-colors focus:border-ring focus:outline-none focus:ring-2 focus:ring-ring/20',
        ]) }}
    >
</div>
