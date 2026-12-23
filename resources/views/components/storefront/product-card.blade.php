@props(['product', 'list' => false])

<article {{ $attributes }} @class([
    'group overflow-hidden rounded-2xl border border-border bg-surface transition-colors duration-200 hover:border-primary/30',
    'flex min-h-36 items-stretch sm:min-h-40' => $list,
])>
    <a href="{{ route('products.show', $product->slug) }}" wire:navigate aria-label="تفاصيل {{ $product->name }}" @class([
        'block overflow-hidden bg-muted',
        'aspect-[4/3]' => ! $list,
        'aspect-square w-24 shrink-0 sm:w-40' => $list,
    ])>
        @if ($product->image)
            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($product->image) }}" alt="{{ $product->name }}" @class([
                'h-full w-full object-cover transition-transform duration-300 group-hover:scale-[1.02]',
                'aspect-[4/3]' => ! $list,
            ])>
        @else
            <span class="grid h-full w-full place-items-center text-muted-foreground" aria-hidden="true">
                <x-icon name="package" class="h-10 w-10" />
            </span>
        @endif
    </a>

    <div @class([
        'flex min-w-0 flex-1 flex-col p-3 sm:p-4',
        'justify-center' => $list,
    ])>
        <div dir="rtl" class="flex min-w-0 items-start justify-between gap-2.5">
            <h2 @class([
                'min-w-0 flex-1 font-bold leading-6 text-foreground',
                'line-clamp-2 text-sm sm:text-base' => ! $list,
                'line-clamp-2 text-sm sm:text-lg' => $list,
            ])>
                <a href="{{ route('products.show', $product->slug) }}" wire:navigate class="transition-colors hover:text-primary">{{ $product->name }}</a>
            </h2>
            <x-ui.status-badge :status="$product->is_active ? 'active' : 'inactive'" :label="$product->is_active ? 'متاح' : 'غير متاح'" class="shrink-0" />
        </div>

        <p @class(['mt-2 font-bold tabular-nums text-primary', 'text-base sm:text-lg' => ! $list, 'text-sm sm:text-lg' => $list]) dir="auto">{{ $product->formattedPrice() }}</p>
        <p @class([
            'mt-2 text-xs leading-5 text-muted-foreground sm:text-sm sm:leading-6',
            'line-clamp-2',
        ])>{{ $product->description ?: 'لا يوجد وصف إضافي لهذا المنتج.' }}</p>

        <div @class([
            'mt-auto pt-4',
            'flex items-center justify-between gap-3 border-t border-border/70' => $list,
        ])>
            <a href="{{ route('products.show', $product->slug) }}" wire:navigate class="inline-flex items-center gap-1.5 text-xs font-semibold text-link hover:underline">
                عرض التفاصيل <x-icon name="arrow-left" class="h-3.5 w-3.5" />
            </a>
            @if ($list)
                <span class="hidden text-[11px] text-muted-foreground sm:inline">{{ $product->currency }}</span>
            @endif
        </div>
    </div>
</article>
