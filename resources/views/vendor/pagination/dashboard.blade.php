@if ($paginator->hasPages())
    <nav role="navigation" aria-label="التنقل بين الصفحات" class="flex flex-wrap items-center justify-between gap-3 border-t border-border px-5 py-4">
        <p class="text-xs text-muted-foreground">
            عرض
            <span class="font-semibold text-foreground">{{ $paginator->firstItem() }}</span>
            إلى
            <span class="font-semibold text-foreground">{{ $paginator->lastItem() }}</span>
            من أصل
            <span class="font-semibold text-foreground">{{ $paginator->total() }}</span>
        </p>

        <div class="flex items-center gap-1">
            @if ($paginator->onFirstPage())
                <span class="grid h-9 w-9 place-items-center rounded-lg border border-border text-muted-foreground/50" aria-disabled="true">
                    <x-icon name="chevron-right" class="h-4 w-4" />
                </span>
            @else
                <button
                    type="button"
                    wire:click="previousPage('{{ $paginator->getPageName() }}')"
                    class="grid h-9 w-9 place-items-center rounded-lg border border-border text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                    aria-label="الصفحة السابقة"
                >
                    <x-icon name="chevron-right" class="h-4 w-4" />
                </button>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="grid h-9 w-9 place-items-center text-xs text-muted-foreground" aria-disabled="true">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="grid h-9 min-w-9 place-items-center rounded-lg bg-primary px-2 text-xs font-semibold text-primary-foreground" aria-current="page">{{ $page }}</span>
                        @else
                            <button
                                type="button"
                                wire:click="gotoPage({{ $page }}, '{{ $paginator->getPageName() }}')"
                                class="grid h-9 min-w-9 place-items-center rounded-lg border border-border px-2 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                aria-label="الذهاب إلى الصفحة {{ $page }}"
                            >
                                {{ $page }}
                            </button>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <button
                    type="button"
                    wire:click="nextPage('{{ $paginator->getPageName() }}')"
                    class="grid h-9 w-9 place-items-center rounded-lg border border-border text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                    aria-label="الصفحة التالية"
                >
                    <x-icon name="chevron-left" class="h-4 w-4" />
                </button>
            @else
                <span class="grid h-9 w-9 place-items-center rounded-lg border border-border text-muted-foreground/50" aria-disabled="true">
                    <x-icon name="chevron-left" class="h-4 w-4" />
                </span>
            @endif
        </div>
    </nav>
@endif
