<div
    x-data="{
        pending: { status: @js($status), gateway: @js($gateway), dateFrom: @js($dateFrom), dateTo: @js($dateTo) },
        applying: false,
        clearing: false,
        async applyFilters() {
            if (this.applying) {
                return;
            }

            this.applying = true;

            try {
                await $wire.applyFilters(this.pending.status, this.pending.gateway, this.pending.dateFrom, this.pending.dateTo);
            } finally {
                this.applying = false;
            }
        },
        async clearFilters() {
            if (this.clearing) {
                return;
            }

            this.clearing = true;

            try {
                await $wire.clearFilters();
                this.pending = { status: '', gateway: '', dateFrom: '', dateTo: '' };
            } finally {
                this.clearing = false;
            }
        },
    }"
    class="space-y-4"
>
    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <x-dashboard.stat-card title="إجمالي المدفوعات" :value="$this->statistics['total']" icon="credit-card" />
        <x-dashboard.stat-card title="قيد المعالجة" :value="$this->statistics['processing']" icon="clock" trend-tone="warning" />
        <x-dashboard.stat-card title="ناجحة" :value="$this->statistics['succeeded']" icon="check-circle" trend-tone="success" />
        <x-dashboard.stat-card title="فاشلة" :value="$this->statistics['failed']" icon="x-circle" trend-tone="danger" />
    </div>

    <x-ui.card :flat="true" class="p-4 sm:p-5">
        <div class="space-y-4">
            <div class="min-w-0">
                <label for="payment_search" class="sr-only">البحث في المدفوعات</label>
                <x-ui.search-input id="payment_search" name="payment_search" wire:model.live.debounce.450ms="search" placeholder="ابحث برقم الدفع أو الطلب أو العميل أو مرجع البوابة..." />
                @error('search') <p class="mt-1 text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
            </div>

            <div class="border-t border-border pt-4">
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-[repeat(4,minmax(0,1fr))_auto] xl:items-end">
                    <div class="grid min-w-0 gap-1.5">
                        <label for="payment_status" class="text-[11px] font-semibold text-muted-foreground">حالة الدفع</label>
                        <x-ui.select
                            id="payment_status"
                            x-model="pending.status"
                            :value="$status"
                            :options="['' => 'جميع الحالات', 'pending' => 'قيد الانتظار', 'processing' => 'قيد المعالجة', 'succeeded' => 'ناجح', 'failed' => 'فاشل', 'cancelled' => 'ملغى', 'expired' => 'منتهي', 'partially_refunded' => 'مسترد جزئياً', 'refunded' => 'مسترد']"
                            class="w-full"
                            aria-label="حالة الدفع"
                        />
                    </div>

                    <div class="grid min-w-0 gap-1.5">
                        <label for="payment_gateway" class="text-[11px] font-semibold text-muted-foreground">البوابة</label>
                        <x-ui.select
                            id="payment_gateway"
                            x-model="pending.gateway"
                            :value="$gateway"
                            :options="['' => 'جميع البوابات'] + $this->gateways->mapWithKeys(fn ($gateway) => [(string) $gateway->getKey() => $gateway->name])->toArray()"
                            class="w-full"
                            aria-label="بوابة الدفع"
                        />
                    </div>

                    <div class="min-w-0">
                        <x-ui.date-input
                            id="payments_from"
                            x-model="pending.dateFrom"
                            :value="$dateFrom"
                            label="من تاريخ"
                            placeholder="تاريخ البداية"
                            x-bind:data-max-date="pending.dateTo"
                            :error="$errors->has('dateFrom')"
                        />
                    </div>

                    <div class="min-w-0">
                        <x-ui.date-input
                            id="payments_to"
                            x-model="pending.dateTo"
                            :value="$dateTo"
                            label="إلى تاريخ"
                            placeholder="تاريخ الانتهاء"
                            x-bind:data-min-date="pending.dateFrom"
                            :error="$errors->has('dateTo')"
                        />
                    </div>

                    <div class="flex flex-wrap items-center gap-2 sm:col-span-2 xl:col-span-1 xl:self-end">
                        <x-ui.button :flat="true" type="button" variant="accent" size="md" @click="applyFilters()" wire:loading.attr="disabled" x-bind:disabled="applying" wire:target="applyFilters">
                            <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="applyFilters" class="inline-flex items-center gap-2"><x-icon name="filter" class="h-4 w-4" /> تصفية</span>
                            <span wire:loading.inline-flex wire:target="applyFilters" class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /> جار التصفية...</span>
                        </x-ui.button>
                        <x-ui.button :flat="true" type="button" @click="clearFilters()" wire:loading.attr="disabled" x-bind:disabled="clearing" wire:target="clearFilters" variant="ghost" size="md" x-show="$wire.search !== '' || pending.status !== '' || pending.gateway !== '' || pending.dateFrom !== '' || pending.dateTo !== ''" x-cloak>
                            <x-icon name="x" class="h-4 w-4" /> مسح
                        </x-ui.button>
                    </div>
                </div>

                @error('status') <p class="mt-2 text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
                @error('gateway') <p class="mt-1 text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
                @error('dateFrom') <p class="mt-1 text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
                @error('dateTo') <p class="mt-1 text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
            </div>
        </div>
    </x-ui.card>

    <x-ui.card :flat="true" class="overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
            <div class="min-w-0">
                <h2 class="text-sm font-bold text-foreground">جميع المدفوعات</h2>
                <p class="mt-0.5 text-xs text-muted-foreground">عرض {{ $this->payments->count() }} من أصل {{ $this->payments->total() }} عملية دفع.</p>
            </div>
            <span wire:loading.inline-flex wire:target="search,applyFilters,clearFilters,gotoPage,previousPage,nextPage" class="items-center gap-2 text-xs text-muted-foreground"><x-ui.spinner class="h-3.5 w-3.5" /> جار التحديث...</span>
        </div>

        @if ($this->payments->isEmpty())
            <x-ui.empty-state
                class="m-4"
                icon="credit-card"
                :title="$search !== '' || $status !== '' || $gateway !== '' || $dateFrom !== '' || $dateTo !== '' ? 'لا توجد مدفوعات مطابقة' : 'لا توجد مدفوعات'"
                description="ستظهر عمليات الدفع هنا بعد بدء الدفع من المتجر."
            />
        @else
            <div class="overflow-x-auto border-t border-border">
                <table class="w-full min-w-[52rem] border-separate border-spacing-0 text-center text-sm">
                    <thead>
                        <tr>
                            @foreach (['الدفع / الطلب', 'العميل', 'المبلغ', 'البوابة', 'حالة الدفع', 'التواريخ', 'الإجراءات'] as $heading)
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-3 py-4 text-center text-[11px] font-bold text-muted-foreground">{{ $heading }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->payments as $payment)
                            <tr wire:key="admin-payment-{{ $payment->id }}" class="border-b border-border/70 transition-colors last:border-0 hover:bg-muted/40">
                                <td class="px-3 py-3 align-top">
                                    <a href="{{ route('dashboard.payments.show', $payment) }}" wire:navigate class="block break-all font-bold text-link hover:underline" dir="ltr">{{ $payment->payment_number }}</a>
                                    @if ($payment->order)
                                        <a href="{{ route('dashboard.orders.show', $payment->order) }}" wire:navigate class="mt-1 block break-all text-xs text-muted-foreground hover:text-link hover:underline" dir="ltr">{{ $payment->order->order_number }}</a>
                                    @endif
                                </td>
                                <td class="px-3 py-3 align-top">
                                    <span class="block break-words font-semibold text-foreground">{{ $payment->order?->user?->name ?? 'مستخدم محذوف' }}</span>
                                    <span class="mt-0.5 block break-all text-xs text-muted-foreground" dir="ltr">{{ $payment->order?->customer_email }}</span>
                                </td>
                                <td class="whitespace-nowrap px-3 py-3 align-top font-bold tabular-nums text-foreground" dir="auto">{{ number_format($payment->amount / 100, 2) }} {{ $payment->currency }}</td>
                                <td class="px-3 py-3 align-top">
                                    @if ($payment->latestAttempt)
                                        <span class="block text-sm font-semibold text-foreground">{{ $payment->latestAttempt->gateway?->name ?? '—' }}</span>
                                        <span class="mt-0.5 block whitespace-nowrap text-[11px] text-muted-foreground">آخر محاولة #{{ $payment->latestAttempt->attempt_number }}</span>
                                    @else
                                        <span class="text-muted-foreground">—</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3 align-top"><x-ui.status-badge :status="$payment->status->value" /></td>
                                <td class="whitespace-nowrap px-3 py-3 align-top text-xs text-muted-foreground">
                                    <span class="block">إنشاء: {{ $payment->created_at?->locale('ar')->translatedFormat('j F Y، H:i') ?? '—' }}</span>
                                    <span class="mt-0.5 block">اكتمال: {{ $payment->paid_at?->locale('ar')->translatedFormat('j F Y، H:i') ?? '—' }}</span>
                                </td>
                                <td class="px-3 py-3 align-top">
                                    <a href="{{ route('dashboard.payments.show', $payment) }}" wire:navigate class="inline-grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-border hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring" aria-label="عرض تفاصيل الدفع {{ $payment->payment_number }}" title="عرض التفاصيل">
                                        <x-icon name="eye" class="h-4 w-4" />
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($this->payments->hasPages()) <div>{{ $this->payments->links('vendor.pagination.dashboard') }}</div> @endif
        @endif
    </x-ui.card>
</div>
