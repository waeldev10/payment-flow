@props([
    'model',
    'label',
    'description' => null,
])

<div {{ $attributes->merge(['class' => 'flex items-start justify-between gap-4']) }}>
    <div class="min-w-0">
        <p class="text-sm font-semibold text-foreground">{{ $label }}</p>

        @if ($description)
            <p class="mt-0.5 text-[11px] leading-5 text-muted-foreground">{{ $description }}</p>
        @endif
    </div>

    <button
        type="button"
        role="switch"
        x-bind:aria-checked="{{ $model }}"
        x-on:click="{{ $model }} = ! {{ $model }}"
        x-bind:class="{{ $model }} ? 'bg-primary' : 'bg-muted-foreground/40'"
        class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full px-1 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
        aria-label="{{ $label }}"
    >
        <span
            x-bind:class="{{ $model }} ? '-translate-x-5' : 'translate-x-0'"
            class="inline-block h-4 w-4 rounded-full bg-surface transition-transform"
            aria-hidden="true"
        ></span>
    </button>
</div>
