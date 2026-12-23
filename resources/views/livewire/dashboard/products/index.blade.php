<div
    x-data="{
        tab: $wire.entangle('tab').live,
        displayMode: 'table',
        pending: { status: @js($status), sort: @js($sort) },
        confirm: { open: false, action: null, id: null, name: '', processing: false },
        resetPending() {
            this.pending = { status: $wire.status, sort: $wire.sort };
        },
        async applyFilters() {
            await $wire.applyFilters(this.pending.status, this.pending.sort);
        },
        async clearFilters() {
            await $wire.clearFilters();
            this.resetPending();
        },
        openConfirm(detail) {
            this.confirm = { open: true, action: detail.action, id: detail.id, name: detail.name || '', processing: false };
        },
        closeConfirm() {
            if (!this.confirm.processing) {
                this.confirm.open = false;
                this.confirm.action = null;
                this.confirm.id = null;
                this.confirm.name = '';
            }
        },
        async confirmAction() {
            if (!this.confirm.action || !this.confirm.id || this.confirm.processing) {
                return;
            }

            this.confirm.processing = true;

            try {
                if (this.confirm.action === 'delete') {
                    await $wire.deleteProduct(this.confirm.id);
                } else if (this.confirm.action === 'restore') {
                    await $wire.restoreProduct(this.confirm.id);
                } else if (this.confirm.action === 'force-delete') {
                    await $wire.forceDeleteProduct(this.confirm.id);
                }
            } finally {
                this.confirm.processing = false;
                this.closeConfirm();
            }
        },
    }"
    @product-action-requested.window="openConfirm($event.detail)"
    @keydown.escape.window="closeConfirm()"
    class="space-y-4"
>
    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <x-dashboard.stat-card title="إجمالي المنتجات" :value="$this->statistics['total']" icon="package" hint="باستثناء المحذوفة" />
        <x-dashboard.stat-card title="المنتجات النشطة" :value="$this->statistics['active']" icon="check-circle" trend-tone="success" />
        <x-dashboard.stat-card title="المنتجات غير النشطة" :value="$this->statistics['inactive']" icon="clock" trend-tone="neutral" />
        <x-dashboard.stat-card title="المنتجات المحذوفة" :value="$this->statistics['deleted']" icon="trash" trend-tone="danger" />
    </div>

    <div class="grid w-full grid-cols-2 gap-1 rounded-xl border border-border bg-surface p-1 sm:w-80" role="tablist" aria-label="قوائم المنتجات">
        <button
            type="button"
            @click="if (tab !== 'all') tab = 'all'"
            role="tab"
            :aria-selected="tab === 'all' ? 'true' : 'false'"
            :class="tab === 'all' ? 'bg-primary text-primary-foreground ring-1 ring-inset ring-accent/40' : 'text-muted-foreground hover:bg-muted hover:text-foreground'"
            class="w-full rounded-lg px-3 py-2 text-center text-xs font-semibold transition-colors"
        >
            جميع المنتجات
        </button>
        <button
            type="button"
            @click="if (tab !== 'deleted') tab = 'deleted'"
            role="tab"
            :aria-selected="tab === 'deleted' ? 'true' : 'false'"
            :class="tab === 'deleted' ? 'bg-primary text-primary-foreground ring-1 ring-inset ring-accent/40' : 'text-muted-foreground hover:bg-muted hover:text-foreground'"
            class="w-full rounded-lg px-3 py-2 text-center text-xs font-semibold transition-colors"
        >
            المنتجات المحذوفة
        </button>
    </div>

    <x-ui.card :flat="true" class="space-y-3 p-4">
        <div class="flex min-w-0 flex-wrap items-center gap-2">
            <div class="min-w-[12rem] flex-1">
                <label for="product_search" class="sr-only">البحث في المنتجات</label>
                <x-ui.search-input id="product_search" name="product_search" wire:model.live.debounce.450ms="search" placeholder="ابحث باسم المنتج أو رابطه..." />
                @error('search') <p class="mt-1 text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
            </div>

            <div dir="rtl" class="mr-auto flex shrink-0 rounded-xl border border-border bg-background p-1" role="group" aria-label="طريقة عرض المنتجات">
                <button type="button" @click="displayMode = 'grid'" aria-label="عرض شبكي" title="عرض شبكي" :aria-pressed="displayMode === 'grid'" :class="displayMode === 'grid' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'" class="grid h-9 w-9 place-items-center rounded-lg transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">
                    <x-icon name="grid" class="h-4 w-4" />
                </button>
                <button type="button" @click="displayMode = 'table'" aria-label="عرض قائمة" title="عرض قائمة" :aria-pressed="displayMode === 'table'" :class="displayMode === 'table' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'" class="grid h-9 w-9 place-items-center rounded-lg transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">
                    <x-icon name="list" class="h-4 w-4" />
                </button>
            </div>
        </div>

        <div class="flex min-w-0 flex-wrap items-center gap-2 border-t border-border pt-3">
            <x-ui.select x-model="pending.status" :value="$status" :options="['' => 'جميع الحالات', 'active' => 'نشط', 'inactive' => 'غير نشط']" class="min-w-0 w-full flex-1 sm:w-auto" aria-label="حالة المنتج" />
            <x-ui.select x-model="pending.sort" :value="$sort" :options="['newest' => 'الأحدث أولا', 'oldest' => 'الأقدم أولا', 'price_asc' => 'الأقل سعرا', 'price_desc' => 'الأعلى سعرا']" class="min-w-0 w-full flex-1 sm:w-auto" aria-label="ترتيب المنتجات" />

            <x-ui.button :flat="true" type="button" variant="accent" size="md" @click="applyFilters()" wire:loading.attr="disabled" wire:target="applyFilters" class="shrink-0">
                <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="applyFilters" class="inline-flex items-center gap-2"><x-icon name="filter" class="h-4 w-4" /> تصفية</span>
                <span wire:loading.inline-flex wire:target="applyFilters" class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /> جار التصفية...</span>
            </x-ui.button>

            <x-ui.button :flat="true" type="button" @click="clearFilters()" wire:loading.attr="disabled" wire:target="clearFilters" variant="ghost" size="md" x-show="$wire.search !== '' || pending.status !== '' || pending.sort !== 'newest'" x-cloak class="shrink-0">
                <x-icon name="x" class="h-4 w-4" /> مسح
            </x-ui.button>
        </div>
    </x-ui.card>

    <x-ui.card :flat="true" class="overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
            <div>
                <h2 class="text-sm font-bold text-foreground">{{ $tab === 'deleted' ? 'المنتجات المحذوفة' : 'جميع المنتجات' }}</h2>
                <p class="mt-0.5 text-xs text-muted-foreground">عرض {{ $this->products->count() }} من أصل {{ $this->products->total() }} منتج.</p>
            </div>
            <span wire:loading.inline-flex wire:target="search,applyFilters,clearFilters,deleteProduct,restoreProduct,forceDeleteProduct,toggleProduct,gotoPage,previousPage,nextPage" class="items-center gap-2 text-xs text-muted-foreground">
                <x-ui.spinner class="h-3.5 w-3.5" /> جار التحديث...
            </span>
        </div>

        @if ($this->products->isEmpty())
            <x-ui.empty-state class="m-4" icon="package" :title="$search !== '' ? 'لا توجد نتائج مطابقة' : ($tab === 'deleted' ? 'لا توجد منتجات محذوفة' : 'لا توجد منتجات')" description="جرّب تغيير البحث أو خيارات التصفية." />
        @else
            <div x-show="displayMode === 'grid'" x-cloak class="grid gap-3 border-t border-border p-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($this->products as $product)
                    <x-ui.card :flat="true" wire:key="product-card-{{ $product->id }}" class="min-w-0 overflow-hidden">
                        <a href="{{ route('dashboard.products.show', $product) }}" class="block" wire:navigate>
                            @if ($product->image)
                                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($product->image) }}" alt="{{ $product->name }}" class="aspect-[4/3] max-h-48 w-full bg-muted object-cover">
                            @else
                                <div class="grid aspect-[4/3] max-h-48 w-full place-items-center bg-muted text-muted-foreground" aria-hidden="true"><x-icon name="package" class="h-10 w-10" /></div>
                            @endif
                            <div class="space-y-2 p-3 sm:p-4">
                                <div class="flex items-start justify-between gap-3">
                                    <h3 class="line-clamp-2 min-w-0 text-sm font-bold leading-5 text-foreground">{{ $product->name }}</h3>
                                    <x-ui.status-badge :status="$product->trashed() ? 'inactive' : ($product->is_active ? 'active' : 'inactive')" :label="$product->trashed() ? 'محذوف' : null" />
                                </div>
                                <p class="text-sm font-semibold text-primary">{{ $product->formattedPrice() }}</p>
                                <p class="line-clamp-2 text-xs leading-5 text-muted-foreground">{{ $product->description ?: 'لا يوجد وصف للمنتج.' }}</p>
                            </div>
                        </a>
                        <div class="flex flex-wrap gap-2 border-t border-border p-3">
                            <x-ui.button :flat="true" :href="route('dashboard.products.show', $product)" variant="secondary" size="sm">التفاصيل</x-ui.button>
                            @if ($tab === 'deleted')
                                <button type="button" @click="$dispatch('product-action-requested', { action: 'restore', id: @js($product->id), name: @js($product->name) })" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-primary hover:bg-primary/5">استعادة</button>
                                <button type="button" @click="$dispatch('product-action-requested', { action: 'force-delete', id: @js($product->id), name: @js($product->name) })" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-destructive hover:bg-destructive/10">حذف نهائي</button>
                            @else
                                <x-ui.button :flat="true" :href="route('dashboard.products.edit', $product)" variant="secondary" size="sm">تعديل</x-ui.button>
                                <button type="button" wire:click="toggleProduct('{{ $product->id }}')" wire:loading.attr="disabled" wire:target="toggleProduct('{{ $product->id }}')" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-primary hover:bg-primary/5 disabled:opacity-50">
                                    <span wire:loading.remove wire:target="toggleProduct('{{ $product->id }}')">{{ $product->is_active ? 'إلغاء التفعيل' : 'تفعيل' }}</span>
                                    <span wire:loading wire:target="toggleProduct('{{ $product->id }}')" class="inline-flex items-center gap-1"><x-ui.spinner class="h-3 w-3" /> جار التحديث</span>
                                </button>
                                <button type="button" @click="$dispatch('product-action-requested', { action: 'delete', id: @js($product->id), name: @js($product->name) })" class="ms-auto rounded-lg px-2.5 py-1.5 text-xs font-semibold text-destructive hover:bg-destructive/10">حذف</button>
                            @endif
                        </div>
                    </x-ui.card>
                @endforeach
            </div>

            <div x-show="displayMode === 'table'" x-cloak class="overflow-x-auto border-t border-border">
                <table class="w-full min-w-[58rem] border-separate border-spacing-0 text-center text-sm">
                    <thead class="border-b-2 border-border">
                        <tr>
                            <th scope="col" class="w-14 whitespace-nowrap border-y-2 border-border first:border-s-2 last:border-e-2 px-4 py-4 text-center text-[11px] font-bold tracking-wide text-muted-foreground">#</th>
                            <th scope="col" class="whitespace-nowrap border-y-2 border-border first:border-s-2 last:border-e-2 px-5 py-4 text-center text-[11px] font-bold tracking-wide text-muted-foreground">المنتج</th>
                            <th scope="col" class="whitespace-nowrap border-y-2 border-border first:border-s-2 last:border-e-2 px-4 py-4 text-center text-[11px] font-bold tracking-wide text-muted-foreground">السعر</th>
                            <th scope="col" class="whitespace-nowrap border-y-2 border-border first:border-s-2 last:border-e-2 px-4 py-4 text-center text-[11px] font-bold tracking-wide text-muted-foreground">الحالة</th>
                            <th scope="col" class="whitespace-nowrap border-y-2 border-border first:border-s-2 last:border-e-2 px-4 py-4 text-center text-[11px] font-bold tracking-wide text-muted-foreground">تاريخ الإضافة</th>
                            <th scope="col" class="whitespace-nowrap border-y-2 border-border first:border-s-2 last:border-e-2 px-4 py-4 text-center text-[11px] font-bold tracking-wide text-muted-foreground">الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->products as $product)
                            <tr wire:key="product-row-{{ $product->id }}" class="border-b border-border/70 transition-colors last:border-0 hover:bg-muted/40">
                                <td class="px-4 py-3.5 text-center align-middle text-xs font-semibold tabular-nums text-muted-foreground">{{ ($this->products->firstItem() ?? 1) + $loop->index }}</td>
                                <td class="px-4 py-3.5 text-start align-middle">
                                    <a href="{{ route('dashboard.products.show', $product) }}" class="flex min-w-0 items-center justify-start gap-3" wire:navigate>
                                        @if ($product->image)
                                            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($product->image) }}" alt="" class="h-10 w-10 rounded-lg object-cover">
                                        @else
                                            <span class="grid h-10 w-10 place-items-center rounded-lg bg-muted text-muted-foreground"><x-icon name="package" class="h-4 w-4" /></span>
                                        @endif
                                        <span class="min-w-0 flex-1 text-start"><span class="block truncate text-xs font-semibold text-foreground">{{ $product->name }}</span><span class="block truncate text-[10px] text-muted-foreground" dir="ltr">{{ $product->slug }}</span></span>
                                    </a>
                                </td>
                                <td class="px-4 py-3.5 text-center align-middle text-xs font-semibold text-primary">{{ $product->formattedPrice() }}</td>
                                <td class="px-4 py-3.5 text-center align-middle"><x-ui.status-badge :status="$product->trashed() ? 'inactive' : ($product->is_active ? 'active' : 'inactive')" :label="$product->trashed() ? 'محذوف' : null" /></td>
                                <td class="px-4 py-3.5 text-center align-middle text-xs text-muted-foreground">{{ $product->created_at?->locale('ar')->translatedFormat('j F Y') }}</td>
                                <td class="px-4 py-3.5 text-center align-middle">
                                    <div class="flex items-center justify-center gap-1.5">
                                        @if ($tab === 'deleted')
                                            <button type="button" @click="$dispatch('product-action-requested', { action: 'restore', id: @js($product->id), name: @js($product->name) })" class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-border hover:bg-muted hover:text-foreground" aria-label="استعادة المنتج" title="استعادة"><x-icon name="rotate-ccw" class="h-4 w-4" /></button>
                                            <button type="button" @click="$dispatch('product-action-requested', { action: 'force-delete', id: @js($product->id), name: @js($product->name) })" class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-destructive/75 transition-colors hover:border-destructive/20 hover:bg-destructive/10 hover:text-destructive" aria-label="حذف المنتج نهائيا" title="حذف نهائي"><x-icon name="trash" class="h-4 w-4" /></button>
                                        @else
                                            <a href="{{ route('dashboard.products.edit', $product) }}" class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-border hover:bg-muted hover:text-foreground" aria-label="تعديل المنتج" title="تعديل" wire:navigate><x-icon name="pencil" class="h-4 w-4" /></a>
                                            <button type="button" wire:click="toggleProduct('{{ $product->id }}')" wire:loading.attr="disabled" wire:target="toggleProduct('{{ $product->id }}')" class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-border hover:bg-muted hover:text-foreground disabled:opacity-50" aria-label="{{ $product->is_active ? 'إلغاء تفعيل المنتج' : 'تفعيل المنتج' }}" title="{{ $product->is_active ? 'إلغاء التفعيل' : 'تفعيل' }}">
                                                <span wire:loading.remove wire:target="toggleProduct('{{ $product->id }}')"><x-icon :name="$product->is_active ? 'check-circle' : 'circle'" class="h-4 w-4" /></span>
                                                <span wire:loading wire:target="toggleProduct('{{ $product->id }}')"><x-ui.spinner class="h-4 w-4" /></span>
                                            </button>
                                            <button type="button" @click="$dispatch('product-action-requested', { action: 'delete', id: @js($product->id), name: @js($product->name) })" class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-destructive/20 hover:bg-destructive/10 hover:text-destructive" aria-label="حذف المنتج" title="حذف"><x-icon name="trash" class="h-4 w-4" /></button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($this->products->hasPages())
            {{ $this->products->links('vendor.pagination.dashboard') }}
        @endif
    </x-ui.card>

    <x-dashboard.confirmation-dialog title-id="product-confirm-title">
        <h3 id="product-confirm-title" class="text-base font-bold text-foreground" x-text="confirm.action === 'restore' ? 'تأكيد استعادة المنتج' : (confirm.action === 'force-delete' ? 'تأكيد الحذف النهائي للمنتج' : 'تأكيد حذف المنتج')"></h3>
        <p class="mt-2 text-xs leading-5 text-muted-foreground" x-text="confirm.action === 'restore' ? 'سيعاد المنتج إلى قائمة المنتجات المتاحة حسب حالته الحالية.' : (confirm.action === 'force-delete' ? 'سيحذف المنتج نهائيا ولا يمكن استعادته.' : 'سينقل المنتج إلى قائمة المنتجات المحذوفة ويمكن استعادته لاحقا.')"></p>
        <p x-show="confirm.action === 'force-delete'" x-cloak class="mt-2 rounded-lg border border-destructive/30 bg-destructive/5 p-2.5 text-xs font-semibold leading-5 text-destructive">سيتم حذف جميع البيانات المرتبطة بهذا العنصر نهائيًا.</p>
        <p class="mt-2 break-words text-sm font-semibold text-foreground" x-text="confirm.name"></p>

        <x-slot:actions>
            <x-ui.button :flat="true" type="button" variant="secondary" size="md" @click="closeConfirm()" x-bind:disabled="confirm.processing">إلغاء</x-ui.button>
            <x-ui.button :flat="true" type="button" variant="danger" size="md" x-show="confirm.action === 'delete' || confirm.action === 'force-delete'" x-cloak @click="confirmAction()" x-bind:disabled="confirm.processing">
                <span x-show="!confirm.processing" class="inline-flex items-center gap-2"><x-icon name="trash" class="h-4 w-4" /><span x-text="confirm.action === 'force-delete' ? 'حذف نهائي' : 'تأكيد الحذف'"></span></span>
                <span x-show="confirm.processing" x-cloak class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /><span x-text="confirm.action === 'force-delete' ? 'جار الحذف النهائي...' : 'جار الحذف...'"></span></span>
            </x-ui.button>
            <x-ui.button :flat="true" type="button" size="md" x-show="confirm.action === 'restore'" x-cloak @click="confirmAction()" x-bind:disabled="confirm.processing">
                <span x-show="!confirm.processing" class="inline-flex items-center gap-2"><x-icon name="rotate-ccw" class="h-4 w-4" /> تأكيد الاستعادة</span>
                <span x-show="confirm.processing" x-cloak class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /> جار الاستعادة...</span>
            </x-ui.button>
        </x-slot:actions>
    </x-dashboard.confirmation-dialog>
</div>
