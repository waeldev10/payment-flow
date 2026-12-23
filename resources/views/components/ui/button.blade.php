@props([
    'variant' => 'primary',
    'size' => 'md',
    'type' => 'button',
    'href' => null,
    'flat' => false,
])

@php
    $shadow = $flat ? '' : ' shadow-sm';

    $variants = [
        'primary' => 'bg-primary text-primary-foreground' . $shadow . ' hover:bg-primary/90',
        'secondary' => 'border border-border bg-surface text-foreground hover:bg-muted',
        'ghost' => 'text-muted-foreground hover:bg-muted hover:text-foreground',
        'accent' => 'border border-accent bg-accent text-accent-foreground' . $shadow . ' hover:bg-accent/90 active:bg-accent/80',
        'danger' => 'bg-destructive text-destructive-foreground' . $shadow . ' hover:bg-destructive/90',
    ];

    $sizes = [
        'sm' => 'h-8 px-2.5 text-xs gap-1.5',
        'md' => 'h-9 px-3.5 text-sm gap-1.5',
        'lg' => 'h-9 px-4 text-sm gap-2',
    ];

    $classes = 'inline-flex shrink-0 items-center justify-center whitespace-nowrap rounded-lg font-semibold transition-colors disabled:cursor-not-allowed disabled:opacity-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring '
        . ($variants[$variant] ?? $variants['primary']) . ' '
        . ($sizes[$size] ?? $sizes['md']);

    $isInternalLink = str_starts_with($href ?? '', '/')
        ? ! str_starts_with($href, '//')
        : parse_url($href ?? '', PHP_URL_HOST) === request()->getHost();
@endphp

@if ($href)
    <a href="{{ $href }}" @if ($isInternalLink) wire:navigate @endif {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</button>
@endif
