@props(['error' => false])

<select
    {{ $attributes->merge([
        'class' => 'w-full rounded-xl border bg-surface px-3.5 py-2.5 text-sm text-foreground transition-colors focus:border-ring focus:outline-none focus:ring-2 focus:ring-ring/20 '
            . ($error ? 'border-destructive' : 'border-input'),
        'aria-invalid' => $error ? 'true' : 'false',
    ]) }}
>
    {{ $slot }}
</select>
