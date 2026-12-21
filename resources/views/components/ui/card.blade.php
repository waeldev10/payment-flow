@props(['class' => '', 'flat' => false])

<div {{ $attributes->merge(['class' => 'rounded-2xl border border-border bg-surface ' . ($flat ? '' : 'shadow-sm shadow-black/[0.03] ') . $class]) }}>
    {{ $slot }}
</div>
