<div
    x-data="{
        displayMode: 'grid',
        pendingSort: @js($sort),
        async applyFilters() {
            await $wire.applyFilters(this.pendingSort);
        },
        async clearFilters() {
            await $wire.clearFilters();
            this.pendingSort = $wire.sort;
        },
    }"
    class="space-y-5"
>
    <x-ui.card :flat="true" class="space-y-3 p-4">
        <div class="flex min-w-0 items-center gap-2">
            <label for="storefront_product_search" class="sr-only">البحث في المنتجات</label>
            <div class="min-w-0 flex-1">
                <x-ui.search-input id="storefront_product_search" name="storefront_product_search" wire:model.live.debounce.450ms="search" placeholder="ابحث عن منتج..." />
                @error('search') <p class="mt-1 text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
            </div>
            <div dir="rtl" class="flex shrink-0 rounded-xl border border-border bg-background p-1" role="group" aria-label="طريقة عرض المنتجات">
                <button type="button" @click="displayMode = 'grid'" aria-label="عرض شبكي" title="عرض شبكي" :aria-pressed="displayMode === 'grid'" :class="displayMode === 'grid' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'" class="grid h-9 w-9 place-items-center rounded-lg transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">
                    <x-icon name="grid" class="h-4 w-4" />
                </button>
                <button type="button" @click="displayMode = 'list'" aria-label="عرض قائمة" title="عرض قائمة" :aria-pressed="displayMode === 'list'" :class="displayMode === 'list' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'" class="grid h-9 w-9 place-items-center rounded-lg transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">
                    <x-icon name="list" class="h-4 w-4" />
                </button>
            </div>
        </div>

        <div class="flex min-w-0 flex-wrap items-center gap-2 border-t border-border pt-3">
            <x-ui.select x-model="pendingSort" :value="$sort" :options="['newest' => 'الأحدث أولا', 'oldest' => 'الأقدم أولا', 'price_asc' => 'الأقل سعرا', 'price_desc' => 'الأعلى سعرا']" class="min-w-0 w-full flex-1 sm:w-auto" aria-label="ترتيب المنتجات" />

            <x-ui.button :flat="true" type="button" variant="accent" size="md" @click="applyFilters()" wire:loading.attr="disabled" wire:target="applyFilters">
                <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="applyFilters" class="inline-flex items-center gap-2"><x-icon name="filter" class="h-4 w-4" /> تصفية</span>
                <span wire:loading.inline-flex wire:target="applyFilters" class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /> جار التصفية...</span>
            </x-ui.button>
            <x-ui.button :flat="true" type="button" variant="ghost" size="md" @click="clearFilters()" wire:loading.attr="disabled" wire:target="clearFilters" x-show="$wire.search !== '' || pendingSort !== 'newest'" x-cloak>
                <x-icon name="x" class="h-4 w-4" /> مسح
            </x-ui.button>

        </div>
    </x-ui.card>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-muted-foreground">عرض {{ $this->products->count() }} من أصل {{ $this->products->total() }} منتج متاح.</p>
        <span wire:loading.inline-flex wire:target="search,applyFilters,clearFilters,gotoPage,previousPage,nextPage" class="items-center gap-2 text-xs text-muted-foreground">
            <x-ui.spinner class="h-3.5 w-3.5" /> جار التحديث...
        </span>
    </div>

    @if ($this->products->isEmpty())
        <x-ui.empty-state wire:key="storefront-products-empty" icon="package" :title="$search !== '' ? 'لا توجد نتائج مطابقة' : 'لا توجد منتجات متاحة حاليا'" description="جرّب البحث بكلمات أخرى أو عدّل ترتيب النتائج." />
    @else
        <div wire:key="storefront-products-grid" x-show="displayMode === 'grid'" x-cloak class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-3">
            @foreach ($this->products as $product)
                <x-storefront.product-card wire:key="store-product-grid-{{ $product->id }}" :product="$product" />
            @endforeach
        </div>
        <div wire:key="storefront-products-list" x-show="displayMode === 'list'" x-cloak class="grid gap-3 lg:grid-cols-2">
            @foreach ($this->products as $product)
                <x-storefront.product-card wire:key="store-product-list-{{ $product->id }}" :product="$product" :list="true" />
            @endforeach
        </div>
    @endif

    @if ($this->products->hasMorePages())
        <div class="flex justify-center pt-2">
            <x-ui.button type="button" wire:click="loadMore" wire:loading.attr="disabled" wire:target="loadMore" class="min-w-36">
                <span wire:loading.remove.inline-flex wire:target="loadMore">عرض المزيد</span>
                <span wire:loading.inline-flex wire:target="loadMore" class="items-center gap-2"><x-ui.spinner class="h-4 w-4" /> جارٍ التحميل...</span>
            </x-ui.button>
        </div>
    @endif
</div>
