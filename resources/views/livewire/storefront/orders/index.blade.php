<div
    x-data="{
        pending: { status: @js($status), dateFrom: @js($dateFrom), dateTo: @js($dateTo) },
        async applyFilters() {
            await $wire.applyFilters(this.pending.status, this.pending.dateFrom, this.pending.dateTo);
        },
        async clearFilters() {
            await $wire.clearFilters();
            this.pending = { status: '', dateFrom: '', dateTo: '' };
        },
    }"
    class="space-y-5"
>
    <x-ui.card :flat="true" class="space-y-3 p-4 sm:p-5">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-end">
            <div class="min-w-0 flex-1">
                <label for="customer_order_search" class="sr-only">البحث في الطلبات</label>
                <x-ui.search-input id="customer_order_search" name="customer_order_search" wire:model.live.debounce.450ms="search" placeholder="ابحث برقم الطلب أو اسم المنتج..." />
                @error('search') <p class="mt-1 text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
            </div>

            <div class="flex min-w-0 flex-wrap items-end gap-2">
                <div class="grid min-w-0 w-full gap-1.5 sm:w-44">
                    <span class="text-[11px] font-semibold text-muted-foreground">حالة الطلب</span>
                    <x-ui.select
                        id="customer_orders_status"
                        x-model="pending.status"
                        :value="$status"
                        :options="['' => 'جميع الحالات', 'pending' => 'قيد الانتظار', 'paid' => 'مدفوع', 'partially_refunded' => 'مسترد جزئياً', 'refunded' => 'مسترد', 'cancelled' => 'ملغي']"
                        class="w-full"
                        aria-label="حالة الطلب"
                    />
                </div>

                <div class="min-w-0 w-full sm:w-40">
                    <x-ui.date-input
                        id="customer_orders_from"
                        x-model="pending.dateFrom"
                        :value="$dateFrom"
                        label="من تاريخ"
                        placeholder="تاريخ البداية"
                        x-bind:data-max-date="pending.dateTo"
                        :error="$errors->has('dateFrom')"
                    />
                </div>

                <div class="min-w-0 w-full sm:w-40">
                    <x-ui.date-input
                        id="customer_orders_to"
                        x-model="pending.dateTo"
                        :value="$dateTo"
                        label="إلى تاريخ"
                        placeholder="تاريخ الانتهاء"
                        x-bind:data-min-date="pending.dateFrom"
                        :error="$errors->has('dateTo')"
                    />
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <x-ui.button :flat="true" type="button" variant="accent" size="md" @click="applyFilters()" wire:loading.attr="disabled" wire:target="applyFilters">
                        <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="applyFilters" class="inline-flex items-center gap-2"><x-icon name="filter" class="h-4 w-4" /> تصفية</span>
                        <span wire:loading.inline-flex wire:target="applyFilters" class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /> جار التصفية...</span>
                    </x-ui.button>

                    <x-ui.button :flat="true" type="button" @click="clearFilters()" wire:loading.attr="disabled" wire:target="clearFilters" variant="ghost" size="md" x-show="$wire.search !== '' || pending.status !== '' || pending.dateFrom !== '' || pending.dateTo !== ''" x-cloak>
                        <x-icon name="x" class="h-4 w-4" /> مسح
                    </x-ui.button>
                </div>
            </div>
        </div>

        @error('status') <p class="text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
        @error('dateFrom') <p class="text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
        @error('dateTo') <p class="text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
    </x-ui.card>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-muted-foreground">عرض {{ $this->orders->count() }} من أصل {{ $this->orders->total() }} طلب.</p>
        <span wire:loading.inline-flex wire:target="search,applyFilters,clearFilters,loadMore" class="items-center gap-2 text-xs text-muted-foreground">
            <x-ui.spinner class="h-3.5 w-3.5" /> جار التحديث...
        </span>
    </div>

    @if ($this->orders->isEmpty())
        <x-ui.empty-state wire:key="customer-orders-empty" icon="shopping-bag" :title="$search !== '' || $status !== '' || $dateFrom !== '' || $dateTo !== '' ? 'لا توجد طلبات مطابقة' : 'لا توجد طلبات بعد'" description="ستظهر طلباتك هنا بعد إتمام الطلب من صفحة المنتج.">
            @if ($search === '' && $status === '' && $dateFrom === '' && $dateTo === '')
                <x-ui.button :href="route('products.index')" size="sm">تصفح المنتجات</x-ui.button>
            @endif
        </x-ui.empty-state>
    @else
        <div wire:key="customer-orders-grid" class="grid gap-4 lg:grid-cols-2">
            @foreach ($this->orders as $order)
                <a wire:key="customer-order-{{ $order->id }}" href="{{ route('orders.show', $order) }}" wire:navigate class="group flex min-w-0 flex-col overflow-hidden rounded-2xl border border-border bg-surface transition-colors hover:border-primary/40">
                    <div class="flex min-w-0 items-start justify-between gap-3 p-4 sm:p-5">
                        <div class="min-w-0">
                            <p class="text-[11px] font-medium text-muted-foreground">رقم الطلب</p>
                            <h2 class="mt-1 break-all text-sm font-bold text-foreground" dir="ltr">{{ $order->order_number }}</h2>
                            <p class="mt-1.5 inline-flex items-center gap-1.5 text-xs text-muted-foreground">
                                <x-icon name="calendar" class="h-3.5 w-3.5" />
                                <span>{{ $order->created_at?->locale('ar')->translatedFormat('j F Y، H:i') }}</span>
                            </p>
                        </div>
                        <x-ui.status-badge :status="$order->status->value" class="shrink-0" />
                    </div>

                    <div class="flex-1 border-t border-border bg-background/30 p-4 sm:p-5">
                        @if ($order->items->isNotEmpty())
                            <div class="space-y-3">
                                @foreach ($order->items->take(2) as $item)
                                    <div wire:key="customer-order-item-{{ $order->id }}-{{ $item->id }}" class="flex min-w-0 items-center gap-3">
                                        <span class="grid h-11 w-11 shrink-0 place-items-center overflow-hidden rounded-xl border border-border bg-muted text-muted-foreground" aria-hidden="true">
                                            @if ($item->product?->image)
                                                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($item->product->image) }}" alt="" class="h-full w-full object-cover">
                                            @else
                                                <x-icon name="package" class="h-4 w-4" />
                                            @endif
                                        </span>
                                        <div class="min-w-0 flex-1">
                                            <p class="truncate text-sm font-semibold text-foreground">{{ $item->product_name }}</p>
                                            <p class="mt-0.5 text-xs text-muted-foreground">الكمية: {{ $item->quantity }}</p>
                                        </div>
                                        <span class="shrink-0 text-xs font-semibold tabular-nums text-foreground" dir="auto">{{ number_format($item->total_price / 100, 2) }} {{ $order->currency }}</span>
                                    </div>
                                @endforeach
                                @if ($order->items->count() > 2)
                                    <p class="pt-1 text-[11px] text-muted-foreground">وتوجد {{ $order->items->count() - 2 }} منتجات أخرى في هذا الطلب.</p>
                                @endif
                            </div>
                        @else
                            <p class="text-xs text-muted-foreground">لا توجد منتجات مسجلة لهذا الطلب.</p>
                        @endif
                    </div>

                    <div class="flex items-center justify-between gap-3 border-t border-border px-4 py-3.5 sm:px-5">
                        <div class="min-w-0">
                            <span class="block text-[11px] text-muted-foreground">إجمالي الطلب</span>
                            <span class="text-base font-bold tabular-nums text-primary" dir="auto">{{ number_format($order->total_amount / 100, 2) }} {{ $order->currency }}</span>
                        </div>
                        <span class="inline-flex shrink-0 items-center gap-1.5 text-xs font-semibold text-primary transition-transform group-hover:-translate-x-0.5">
                            عرض التفاصيل
                            <x-icon name="arrow-left" class="h-4 w-4" />
                        </span>
                    </div>
                </a>
            @endforeach
        </div>

        @if ($this->orders->hasMorePages())
            <div class="flex justify-center pt-2">
                <x-ui.button type="button" wire:click="loadMore" wire:loading.attr="disabled" wire:target="loadMore" class="min-w-36">
                    <span wire:loading.remove.inline-flex wire:target="loadMore">عرض المزيد</span>
                    <span wire:loading.inline-flex wire:target="loadMore" class="items-center gap-2"><x-ui.spinner class="h-4 w-4" /> جارٍ التحميل...</span>
                </x-ui.button>
            </div>
        @endif
    @endif
</div>
