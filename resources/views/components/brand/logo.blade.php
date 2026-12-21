@props([
    'href' => null,
    'showWordmark' => true,
    'class' => '',
    'flat' => false,
])

<a
    href="{{ $href ?? route('home') }}"
    {{ $attributes->merge(['class' => 'group inline-flex min-w-0 items-center gap-2.5 rounded-xl focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring ' . $class]) }}
    aria-label="{{ config('app.name', 'Payment Flow') }}"
>
    <span @class([
        'grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-primary text-primary-foreground',
        'shadow-sm ring-1 ring-primary/10' => ! $flat,
        'border border-primary/10' => $flat,
    ])>
        <svg class="h-[22px] w-[22px]" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <rect x="3" y="6" width="18" height="12" rx="3" stroke="currentColor" stroke-width="1.8" />
            <path d="M3 10h18" stroke="currentColor" stroke-width="1.8" />
            <circle cx="17" cy="15" r="1.4" fill="var(--color-accent)" />
        </svg>
    </span>

    @if ($showWordmark)
        <span class="min-w-0">
            <span class="block truncate text-[15px] font-bold leading-tight tracking-tight text-foreground">Payment Flow</span>
            <span class="block truncate text-[10px] font-medium leading-tight text-muted-foreground">مدفوعات بسيطة</span>
        </span>
    @endif
</a>
