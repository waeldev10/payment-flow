<div
    x-data="{
        tab: $wire.entangle('tab').live,
        pending: { status: @js($status), dateFrom: @js($dateFrom), dateTo: @js($dateTo) },
        async applyFilters() {
            await $wire.applyFilters(this.pending.status, this.pending.dateFrom, this.pending.dateTo);
        },
        async clearFilters() {
            await $wire.clearFilters();
            this.pending = { status: '', dateFrom: '', dateTo: '' };
        },
    }"
    class="space-y-4"
>
    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <x-dashboard.stat-card title="إجمالي الطلبات" :value="$this->statistics['total']" icon="shopping-bag" hint="باستثناء المحذوفة" />
        <x-dashboard.stat-card title="الطلبات قيد الانتظار" :value="$this->statistics['pending']" icon="clock" trend-tone="warning" />
        <x-dashboard.stat-card title="الطلبات المدفوعة" :value="$this->statistics['paid']" icon="check-circle" trend-tone="success" />
        <x-dashboard.stat-card title="الطلبات الملغاة" :value="$this->statistics['cancelled']" icon="x-circle" trend-tone="danger" />
    </div>

    <div class="grid w-full grid-cols-2 gap-1 rounded-xl border border-border bg-surface p-1 sm:w-80" role="tablist" aria-label="قوائم الطلبات">
        <button
            type="button"
            @click="if (tab !== 'orders') tab = 'orders'"
            role="tab"
            :aria-selected="tab === 'orders' ? 'true' : 'false'"
            :class="tab === 'orders' ? 'bg-primary text-primary-foreground ring-1 ring-inset ring-accent/40' : 'text-muted-foreground hover:bg-muted hover:text-foreground'"
            class="w-full rounded-lg px-3 py-2 text-center text-xs font-semibold transition-colors"
        >
            الطلبات
        </button>
        <button
            type="button"
            @click="if (tab !== 'deleted') tab = 'deleted'"
            role="tab"
            :aria-selected="tab === 'deleted' ? 'true' : 'false'"
            :class="tab === 'deleted' ? 'bg-primary text-primary-foreground ring-1 ring-inset ring-accent/40' : 'text-muted-foreground hover:bg-muted hover:text-foreground'"
            class="w-full rounded-lg px-3 py-2 text-center text-xs font-semibold transition-colors"
        >
            الطلبات المحذوفة
        </button>
    </div>

    <x-ui.card :flat="true" class="space-y-3 p-4 sm:p-5">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-end">
            <div class="min-w-0 flex-1">
                <label for="order_search" class="sr-only">البحث في الطلبات</label>
                <x-ui.search-input id="order_search" name="order_search" wire:model.live.debounce.450ms="search" placeholder="ابحث برقم الطلب أو اسم العميل أو بريده..." />
                @error('search') <p class="mt-1 text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
            </div>

            <div class="flex min-w-0 flex-wrap items-end gap-2">
                <div class="grid min-w-0 w-full gap-1.5 sm:w-44">
                    <span class="text-[11px] font-semibold text-muted-foreground">حالة الطلب</span>
                    <x-ui.select
                        id="admin_orders_status"
                        x-model="pending.status"
                        :value="$status"
                        :options="['' => 'جميع الحالات', 'pending' => 'قيد الانتظار', 'paid' => 'مدفوع', 'partially_refunded' => 'مسترد جزئياً', 'refunded' => 'مسترد', 'cancelled' => 'ملغي']"
                        class="w-full"
                        aria-label="حالة الطلب"
                    />
                </div>

                <div class="min-w-0 w-full sm:w-40">
                    <x-ui.date-input
                        id="admin_orders_from"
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
                        id="admin_orders_to"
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

    <x-ui.card :flat="true" class="overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
            <div class="min-w-0">
                <h2 class="text-sm font-bold text-foreground">{{ $tab === 'deleted' ? 'الطلبات المحذوفة' : 'جميع الطلبات' }}</h2>
                <p class="mt-0.5 text-xs text-muted-foreground">عرض {{ $this->orders->count() }} من أصل {{ $this->orders->total() }} طلب.</p>
                @if ($tab === 'deleted')
                    <p class="mt-1 text-[11px] leading-5 text-muted-foreground">يمكن استعادة الطلبات المحذوفة. الحذف النهائي متاح فقط عند عدم وجود سجلات دفع مرتبطة بالطلب، وسيُحذف معه سجل منتجات الطلب.</p>
                @endif
            </div>
            <span wire:loading.inline-flex wire:target="search,applyFilters,clearFilters,deleteOrder,restoreOrder,forceDeleteOrder,gotoPage,previousPage,nextPage" class="items-center gap-2 text-xs text-muted-foreground"><x-ui.spinner class="h-3.5 w-3.5" /> جار التحديث...</span>
        </div>
        @error('order') <p class="border-t border-border px-5 py-3 text-xs font-medium text-destructive">{{ $message }}</p> @enderror

        @if ($this->orders->isEmpty())
            <x-ui.empty-state
                class="m-4"
                icon="shopping-bag"
                :title="$search !== '' || $status !== '' || $dateFrom !== '' || $dateTo !== ''
                    ? ($tab === 'deleted' ? 'لا توجد طلبات محذوفة مطابقة' : 'لا توجد طلبات مطابقة')
                    : ($tab === 'deleted' ? 'لا توجد طلبات محذوفة' : 'لا توجد طلبات بعد')"
                :description="$tab === 'deleted'
                    ? 'ستظهر الطلبات المحذوفة هنا بعد حذفها من القائمة النشطة.'
                    : 'ستظهر الطلبات هنا عند إنشائها من المتجر.'"
            />
        @else
            <div class="overflow-x-auto border-t border-border">
                <table class="w-full min-w-[62rem] border-separate border-spacing-0 text-center text-sm">
                    <thead>
                        <tr>
                            <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">رقم الطلب</th>
                            <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">العميل</th>
                            <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">التاريخ</th>
                            @if ($tab === 'deleted')
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">تاريخ الحذف</th>
                            @endif
                            <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">الإجمالي</th>
                            <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">الحالة</th>
                            <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->orders as $order)
                            <tr wire:key="order-row-{{ $tab }}-{{ $order->id }}" class="border-b border-border/70 transition-colors last:border-0 hover:bg-muted/40">
                                <td class="px-4 py-3 font-bold text-foreground" dir="ltr">{{ $order->order_number }}</td>
                                <td class="px-4 py-3">
                                    <span class="block font-semibold text-foreground">{{ $order->user?->name ?? 'مستخدم محذوف' }}</span>
                                    <span class="block text-xs text-muted-foreground" dir="ltr">{{ $order->customer_email }}</span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-xs text-muted-foreground">{{ $order->created_at?->locale('ar')->translatedFormat('j F Y') }}</td>
                                @if ($tab === 'deleted')
                                    <td class="whitespace-nowrap px-4 py-3 text-xs text-muted-foreground">{{ $order->deleted_at?->locale('ar')->translatedFormat('j F Y') }}</td>
                                @endif
                                <td class="whitespace-nowrap px-4 py-3 font-bold tabular-nums text-foreground" dir="auto">{{ number_format($order->total_amount / 100, 2) }} {{ $order->currency }}</td>
                                <td class="px-4 py-3"><x-ui.status-badge :status="$order->status->value" /></td>
                                <td class="px-4 py-3">
                                    <div
                                        x-data="{
                                            confirm: { open: false },
                                            restoreConfirm: { open: false },
                                            openConfirm() {
                                                this.confirm.open = true;
                                            },
                                            closeConfirm() {
                                                this.confirm.open = false;
                                            },
                                            openRestoreConfirm() {
                                                this.restoreConfirm.open = true;
                                            },
                                            closeRestoreConfirm() {
                                                this.restoreConfirm.open = false;
                                            },
                                        }"
                                        @keydown.escape.window="closeConfirm(); closeRestoreConfirm()"
                                        class="flex items-center justify-center gap-1.5"
                                    >
                                        @if ($tab === 'deleted')
                                            @php
                                                $canForceDelete = $order->status->value === 'cancelled'
                                                    && (int) ($order->all_payments_count ?? 0) === 0;
                                            @endphp
                                            <button
                                                type="button"
                                                @click="openRestoreConfirm()"
                                                class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-primary transition-colors hover:border-primary/20 hover:bg-primary/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                aria-label="استعادة الطلب {{ $order->order_number }}"
                                                title="استعادة الطلب"
                                            >
                                                <x-icon name="rotate-ccw" class="h-4 w-4" />
                                            </button>
                                            @if ($canForceDelete)
                                                <button
                                                    type="button"
                                                    @click="openConfirm()"
                                                    class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-destructive/75 transition-colors hover:border-destructive/20 hover:bg-destructive/10 hover:text-destructive focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                    aria-label="حذف الطلب {{ $order->order_number }} نهائياً"
                                                    title="حذف نهائي"
                                                >
                                                    <x-icon name="trash" class="h-4 w-4" />
                                                </button>
                                            @else
                                                <button
                                                    type="button"
                                                    disabled
                                                    aria-disabled="true"
                                                    aria-label="لا يمكن الحذف النهائي للطلب {{ $order->order_number }} لوجود سجلات دفع محفوظة"
                                                    title="لا يمكن الحذف النهائي لوجود سجلات دفع محفوظة"
                                                    class="grid h-8 w-8 cursor-not-allowed place-items-center rounded-lg border border-transparent text-muted-foreground/40 opacity-50"
                                                >
                                                    <x-icon name="trash" class="h-4 w-4" />
                                                </button>
                                            @endif
                                        @else
                                            @php
                                                $canDelete = $order->status->value === 'cancelled'
                                                    && ! $order->has_unsafe_payments
                                                    && ! $order->has_unsafe_attempts
                                                    && ! $order->has_unsafe_refunds;
                                            @endphp
                                            <a href="{{ route('dashboard.orders.show', $order) }}" wire:navigate class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-border hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring" aria-label="عرض تفاصيل الطلب {{ $order->order_number }}" title="عرض التفاصيل">
                                                <x-icon name="eye" class="h-4 w-4" />
                                            </a>
                                            @if ($canDelete)
                                                <button
                                                    type="button"
                                                    @click="openConfirm()"
                                                    class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-destructive/20 hover:bg-destructive/10 hover:text-destructive focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                    aria-label="حذف الطلب {{ $order->order_number }}"
                                                    title="حذف الطلب"
                                                >
                                                    <x-icon name="trash" class="h-4 w-4" />
                                                </button>
                                            @elseif ($order->status->value === 'cancelled')
                                                <button
                                                    type="button"
                                                    disabled
                                                    aria-disabled="true"
                                                    aria-label="لا يمكن حذف الطلب {{ $order->order_number }} لوجود سجل دفع محفوظ أو حالة غير محسومة"
                                                    title="لا يمكن حذف الطلب لوجود سجل دفع محفوظ أو حالة غير محسومة"
                                                    class="grid h-8 w-8 cursor-not-allowed place-items-center rounded-lg border border-transparent text-muted-foreground/40 opacity-50"
                                                >
                                                    <x-icon name="trash" class="h-4 w-4" />
                                                </button>
                                            @endif
                                        @endif

                                        @if ($tab === 'deleted')
                                            <x-dashboard.confirmation-dialog :title-id="'order-restore-confirm-title-'.$order->id">
                                                <h3 id="order-restore-confirm-title-{{ $order->id }}" class="text-base font-bold text-foreground">تأكيد استعادة الطلب</h3>
                                                <p class="mt-2 text-xs leading-5 text-muted-foreground">ستعود حالة الطلب كما كانت قبل النقل إلى المحذوفات مع الاحتفاظ بجميع سجلاته.</p>
                                                <p class="mt-2 break-all text-sm font-semibold text-foreground" dir="ltr">{{ $order->order_number }}</p>
                                                @error('order')
                                                    <p class="mt-2 text-xs font-medium text-destructive">{{ $message }}</p>
                                                @enderror

                                                <x-slot:actions>
                                                    <x-ui.button :flat="true" type="button" variant="secondary" size="md" @click="closeRestoreConfirm()" wire:loading.attr="disabled" wire:target="restoreOrder">إلغاء</x-ui.button>
                                                    <x-ui.button :flat="true" type="button" variant="primary" size="md" wire:click="restoreOrder('{{ $order->id }}')" wire:loading.attr="disabled" wire:target="restoreOrder">
                                                        <span wire:loading.remove.inline-flex wire:target="restoreOrder" class="inline-flex items-center gap-2">
                                                            <x-icon name="rotate-ccw" class="h-4 w-4" />
                                                            <span>تأكيد الاستعادة</span>
                                                        </span>
                                                        <span wire:loading.inline-flex wire:target="restoreOrder" class="inline-flex items-center gap-2">
                                                            <x-ui.spinner class="h-4 w-4" />
                                                            <span>جار الاستعادة...</span>
                                                        </span>
                                                    </x-ui.button>
                                                </x-slot:actions>
                                            </x-dashboard.confirmation-dialog>
                                        @endif

                                        @if ($tab === 'deleted' && $canForceDelete)
                                            <x-dashboard.confirmation-dialog :title-id="'order-confirm-title-'.$order->id">
                                                <h3 id="order-confirm-title-{{ $order->id }}" class="text-base font-bold text-foreground">تأكيد الحذف النهائي للطلب</h3>
                                                <p class="mt-2 text-xs leading-5 text-muted-foreground">سيُحذف الطلب نهائياً ولا يمكن التراجع عن هذا الإجراء.</p>
                                                <p class="mt-2 rounded-lg border border-destructive/30 bg-destructive/5 p-2.5 text-xs font-semibold leading-5 text-destructive">
                                                    لا يمكن الحذف النهائي إذا كان الطلب مرتبطاً بسجلات دفع محفوظة. سيتم حذف منتجات الطلب المرتبطة معه.
                                                </p>
                                                <p class="mt-2 break-all text-sm font-semibold text-foreground" dir="ltr">{{ $order->order_number }}</p>
                                                @error('order')
                                                    <p class="mt-2 text-xs font-medium text-destructive">{{ $message }}</p>
                                                @enderror

                                                <x-slot:actions>
                                                    <x-ui.button :flat="true" type="button" variant="secondary" size="md" @click="closeConfirm()" wire:loading.attr="disabled" wire:target="forceDeleteOrder">إلغاء</x-ui.button>
                                                    <x-ui.button :flat="true" type="button" variant="danger" size="md" wire:click="forceDeleteOrder('{{ $order->id }}')" wire:loading.attr="disabled" wire:target="forceDeleteOrder">
                                                        <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="forceDeleteOrder" class="inline-flex items-center gap-2">
                                                            <x-icon name="trash" class="h-4 w-4" />
                                                            <span>تأكيد الحذف النهائي</span>
                                                        </span>
                                                        <span wire:loading.inline-flex wire:target="forceDeleteOrder" class="inline-flex items-center gap-2">
                                                            <x-ui.spinner class="h-4 w-4" />
                                                            <span>جار الحذف النهائي...</span>
                                                        </span>
                                                    </x-ui.button>
                                                </x-slot:actions>
                                            </x-dashboard.confirmation-dialog>
                                        @elseif ($tab === 'orders' && $canDelete)
                                            <x-dashboard.confirmation-dialog :title-id="'order-confirm-title-'.$order->id">
                                                <h3 id="order-confirm-title-{{ $order->id }}" class="text-base font-bold text-foreground">تأكيد حذف الطلب</h3>
                                                <p class="mt-2 text-xs leading-5 text-muted-foreground">سيُنقل الطلب إلى قائمة الطلبات المحذوفة مع الاحتفاظ بسجل المنتجات وسجلات الدفع التاريخية.</p>
                                                <p class="mt-2 break-all text-sm font-semibold text-foreground" dir="ltr">{{ $order->order_number }}</p>
                                                @error('order')
                                                    <p class="mt-2 text-xs font-medium text-destructive">{{ $message }}</p>
                                                @enderror

                                                <x-slot:actions>
                                                    <x-ui.button :flat="true" type="button" variant="secondary" size="md" @click="closeConfirm()" wire:loading.attr="disabled" wire:target="deleteOrder">إلغاء</x-ui.button>
                                                    <x-ui.button :flat="true" type="button" variant="danger" size="md" wire:click="deleteOrder('{{ $order->id }}')" wire:loading.attr="disabled" wire:target="deleteOrder">
                                                        <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="deleteOrder" class="inline-flex items-center gap-2">
                                                            <x-icon name="trash" class="h-4 w-4" />
                                                            <span>تأكيد الحذف</span>
                                                        </span>
                                                        <span wire:loading.inline-flex wire:target="deleteOrder" class="inline-flex items-center gap-2">
                                                            <x-ui.spinner class="h-4 w-4" />
                                                            <span>جار الحذف...</span>
                                                        </span>
                                                    </x-ui.button>
                                                </x-slot:actions>
                                            </x-dashboard.confirmation-dialog>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($this->orders->hasPages()) <div>{{ $this->orders->links('vendor.pagination.dashboard') }}</div> @endif
        @endif
    </x-ui.card>
</div>
