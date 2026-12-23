@props(['items' => []])

@if (count($items) > 0)
    <nav aria-label="مسار التنقل" {{ $attributes->merge(['class' => 'text-xs text-muted-foreground']) }}>
        <ol class="flex flex-wrap items-center gap-1.5">
            @foreach ($items as $item)
                @if (! $loop->first)
                    <li aria-hidden="true" class="text-muted-foreground/50">
                        <x-icon name="chevron-left" class="h-3.5 w-3.5" />
                    </li>
                @endif

                <li>
                    @if (! empty($item['url']) && ! $loop->last)
                        @php
                            $isInternalLink = str_starts_with($item['url'], '/')
                                ? ! str_starts_with($item['url'], '//')
                                : parse_url($item['url'], PHP_URL_HOST) === request()->getHost();
                        @endphp
                        <a href="{{ $item['url'] }}" @if ($isInternalLink) wire:navigate @endif class="rounded transition-colors hover:text-foreground">{{ $item['label'] }}</a>
                    @else
                        <span @if ($loop->last) aria-current="page" @endif class="font-medium text-foreground">{{ $item['label'] }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
