<div
    x-data="{
        tab: $wire.entangle('tab').live,
        pending: { status: @js($status), gateway: @js($gateway), dateFrom: @js($dateFrom), dateTo: @js($dateTo) },
        applying: false,
        clearing: false,
        confirm: { open: false, action: null, id: null, name: '', processing: false },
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
                    await $wire.deletePayment(this.confirm.id);
                } else if (this.confirm.action === 'restore') {
                    await $wire.restorePayment(this.confirm.id);
                } else if (this.confirm.action === 'force-delete') {
                    await $wire.forceDeletePayment(this.confirm.id);
                }
            } finally {
                this.confirm.processing = false;
                this.closeConfirm();
            }
        },
    }"
    @payment-action-requested.window="openConfirm($event.detail)"
    @keydown.escape.window="closeConfirm()"
    class="space-y-4"
>
    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <x-dashboard.stat-card title="إجمالي المدفوعات" :value="$this->statistics['total']" icon="credit-card" hint="باستثناء المحذوفة" />
        <x-dashboard.stat-card title="قيد المعالجة" :value="$this->statistics['processing']" icon="clock" trend-tone="warning" />
        <x-dashboard.stat-card title="ناجحة" :value="$this->statistics['succeeded']" icon="check-circle" trend-tone="success" />
        <x-dashboard.stat-card title="فاشلة" :value="$this->statistics['failed']" icon="x-circle" trend-tone="danger" />
    </div>

    <div class="grid w-full grid-cols-2 gap-1 rounded-xl border border-border bg-surface p-1 sm:w-80" role="tablist" aria-label="قوائم المدفوعات">
        <button
            type="button"
            @click="if (tab !== 'active') tab = 'active'"
            role="tab"
            :aria-selected="tab === 'active' ? 'true' : 'false'"
            :class="tab === 'active' ? 'bg-primary text-primary-foreground ring-1 ring-inset ring-accent/40' : 'text-muted-foreground hover:bg-muted hover:text-foreground'"
            class="w-full rounded-lg px-3 py-2 text-center text-xs font-semibold transition-colors"
        >
            جميع المدفوعات
        </button>
        <button
            type="button"
            @click="if (tab !== 'deleted') tab = 'deleted'"
            role="tab"
            :aria-selected="tab === 'deleted' ? 'true' : 'false'"
            :class="tab === 'deleted' ? 'bg-primary text-primary-foreground ring-1 ring-inset ring-accent/40' : 'text-muted-foreground hover:bg-muted hover:text-foreground'"
            class="w-full rounded-lg px-3 py-2 text-center text-xs font-semibold transition-colors"
        >
            المدفوعات المحذوفة
        </button>
    </div>

    @if ($tab === 'deleted')
        <p class="rounded-xl border border-border bg-surface px-4 py-3 text-xs leading-5 text-muted-foreground">
            تعرض هذه القائمة المدفوعات المحذوفة فقط. استعادة الدفعة تعيدها إلى قائمة المدفوعات، أما الحذف النهائي فيُمنع إذا كانت الدفعة مرتبطة بمحاولات دفع أو استردادات، حتى المحذوفة منها.
        </p>
    @endif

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
                <h2 class="text-sm font-bold text-foreground">{{ $tab === 'deleted' ? 'المدفوعات المحذوفة' : 'جميع المدفوعات' }}</h2>
                <p class="mt-0.5 text-xs text-muted-foreground">عرض {{ $this->payments->count() }} من أصل {{ $this->payments->total() }} عملية دفع.</p>
            </div>
            <span wire:loading.inline-flex wire:target="search,applyFilters,clearFilters,deletePayment,restorePayment,forceDeletePayment,gotoPage,previousPage,nextPage" class="items-center gap-2 text-xs text-muted-foreground"><x-ui.spinner class="h-3.5 w-3.5" /> جار التحديث...</span>
        </div>

        @php
            $hasActiveQuery = $search !== '' || $status !== '' || $gateway !== '' || $dateFrom !== '' || $dateTo !== '';
        @endphp

        @if ($this->payments->isEmpty())
            <x-ui.empty-state
                class="m-4"
                :icon="$tab === 'deleted' ? 'trash' : 'credit-card'"
                :title="$hasActiveQuery ? ($tab === 'deleted' ? 'لا توجد مدفوعات محذوفة مطابقة' : 'لا توجد مدفوعات مطابقة') : ($tab === 'deleted' ? 'لا توجد مدفوعات محذوفة' : 'لا توجد مدفوعات')"
                :description="$tab === 'deleted' ? 'ستظهر هنا المدفوعات التي نُقلت إلى المحذوفات.' : 'ستظهر عمليات الدفع هنا بعد بدء الدفع من المتجر.'"
            />
        @else
            <div class="overflow-x-auto border-t border-border">
                <table class="w-full min-w-[56rem] border-separate border-spacing-0 text-center text-sm">
                    <thead>
                        <tr>
                            @foreach ($tab === 'deleted'
                                ? ['الدفع / الطلب', 'العميل', 'المبلغ', 'البوابة', 'حالة الدفع', 'تاريخ الحذف', 'الإجراءات']
                                : ['الدفع / الطلب', 'العميل', 'المبلغ', 'البوابة', 'حالة الدفع', 'التواريخ', 'الإجراءات'] as $heading)
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-3 py-4 text-center text-[11px] font-bold text-muted-foreground">{{ $heading }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->payments as $payment)
                            <tr wire:key="{{ $tab === 'deleted' ? 'trashed-payment-' : 'admin-payment-' }}{{ $payment->id }}" class="border-b border-border/70 transition-colors last:border-0 hover:bg-muted/40">
                                <td class="px-3 py-3 align-top">
                                    @if ($tab === 'deleted')
                                        <span class="block break-all font-bold text-foreground" dir="ltr">{{ $payment->payment_number }}</span>
                                        @if ($payment->order)
                                            <span class="mt-1 block break-all text-xs text-muted-foreground" dir="ltr">{{ $payment->order->order_number }}</span>
                                        @endif
                                    @else
                                        <a href="{{ route('dashboard.payments.show', $payment) }}" wire:navigate class="block break-all font-bold text-link hover:underline" dir="ltr">{{ $payment->payment_number }}</a>
                                        @if ($payment->order)
                                            <a href="{{ route('dashboard.orders.show', $payment->order) }}" wire:navigate class="mt-1 block break-all text-xs text-muted-foreground hover:text-link hover:underline" dir="ltr">{{ $payment->order->order_number }}</a>
                                        @endif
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
                                @if ($tab === 'deleted')
                                    <td class="whitespace-nowrap px-3 py-3 align-top text-xs text-muted-foreground">{{ $payment->deleted_at?->locale('ar')->translatedFormat('j F Y، H:i') ?? '—' }}</td>
                                @else
                                    <td class="whitespace-nowrap px-3 py-3 align-top text-xs text-muted-foreground">
                                        <span class="block">إنشاء: {{ $payment->created_at?->locale('ar')->translatedFormat('j F Y، H:i') ?? '—' }}</span>
                                        <span class="mt-0.5 block">اكتمال: {{ $payment->paid_at?->locale('ar')->translatedFormat('j F Y، H:i') ?? '—' }}</span>
                                    </td>
                                @endif
                                <td class="px-3 py-3 align-top">
                                    @if ($tab === 'deleted')
                                        <div class="flex flex-wrap items-center justify-center gap-1">
                                            <button
                                                type="button"
                                                @click="$dispatch('payment-action-requested', { action: 'restore', id: @js($payment->id), name: @js($payment->payment_number) })"
                                                class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-border hover:bg-muted hover:text-foreground"
                                                aria-label="استعادة الدفعة {{ $payment->payment_number }}"
                                                title="استعادة"
                                            >
                                                <x-icon name="rotate-ccw" class="h-4 w-4" />
                                            </button>
                                            @if (($payment->attempts_count ?? 0) > 0 || ($payment->refunds_count ?? 0) > 0)
                                                <button
                                                    type="button"
                                                    disabled
                                                    aria-disabled="true"
                                                    aria-label="لا يمكن الحذف النهائي للدفعة {{ $payment->payment_number }} لوجود محاولات دفع أو استردادات محفوظة"
                                                    title="لا يمكن الحذف النهائي لوجود محاولات دفع أو استردادات محفوظة"
                                                    class="grid h-8 w-8 cursor-not-allowed place-items-center rounded-lg border border-transparent text-muted-foreground/40 opacity-50"
                                                >
                                                    <x-icon name="trash" class="h-4 w-4" />
                                                </button>
                                            @else
                                                <button
                                                    type="button"
                                                    @click="$dispatch('payment-action-requested', { action: 'force-delete', id: @js($payment->id), name: @js($payment->payment_number) })"
                                                    class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-destructive/75 transition-colors hover:border-destructive/20 hover:bg-destructive/10 hover:text-destructive"
                                                    aria-label="حذف الدفعة {{ $payment->payment_number }} نهائياً"
                                                    title="حذف نهائي"
                                                >
                                                    <x-icon name="trash" class="h-4 w-4" />
                                                </button>
                                            @endif
                                        </div>
                                    @else
                                        <div class="flex flex-wrap items-center justify-center gap-1">
                                            <a href="{{ route('dashboard.payments.show', $payment) }}" wire:navigate class="inline-grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-border hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring" aria-label="عرض تفاصيل الدفع {{ $payment->payment_number }}" title="عرض التفاصيل">
                                                <x-icon name="eye" class="h-4 w-4" />
                                            </a>
                                            @if (! in_array($payment->status->value, ['pending', 'processing'], true) && ! $payment->has_active_attempts)
                                                <button
                                                    type="button"
                                                    @click="$dispatch('payment-action-requested', { action: 'delete', id: @js($payment->id), name: @js($payment->payment_number) })"
                                                    class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-destructive/20 hover:bg-destructive/10 hover:text-destructive"
                                                    aria-label="حذف الدفعة {{ $payment->payment_number }}"
                                                    title="حذف"
                                                >
                                                    <x-icon name="trash" class="h-4 w-4" />
                                                </button>
                                            @endif
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($this->payments->hasPages()) <div>{{ $this->payments->links('vendor.pagination.dashboard') }}</div> @endif
        @endif
    </x-ui.card>

    <x-dashboard.confirmation-dialog title-id="payment-confirm-title">
        <h3 id="payment-confirm-title" class="text-base font-bold text-foreground" x-text="confirm.action === 'delete' ? 'تأكيد حذف الدفعة' : (confirm.action === 'force-delete' ? 'تأكيد الحذف النهائي للدفعة' : 'تأكيد استعادة الدفعة')"></h3>
        <p class="mt-2 text-xs leading-5 text-muted-foreground" x-text="confirm.action === 'delete' ? 'سيتم نقل الدفعة إلى قائمة المدفوعات المحذوفة ويمكن استعادتها لاحقاً.' : (confirm.action === 'force-delete' ? 'سيتم حذف سجل الدفعة نهائياً ولا يمكن التراجع عن هذا الإجراء.' : 'ستعود الدفعة إلى قائمة المدفوعات مع الاحتفاظ بجميع سجلاتها.')"></p>
        <p x-show="confirm.action === 'force-delete'" x-cloak class="mt-2 rounded-lg border border-destructive/30 bg-destructive/5 p-2.5 text-xs font-semibold leading-5 text-destructive">
            لا يمكن الحذف النهائي إذا كانت الدفعة مرتبطة بمحاولات دفع أو استردادات محفوظة.
        </p>
        <p class="mt-2 break-all text-sm font-semibold text-foreground" dir="ltr" x-text="confirm.name"></p>

        <x-slot:actions>
            <x-ui.button :flat="true" type="button" variant="secondary" size="md" @click="closeConfirm()" x-bind:disabled="confirm.processing">إلغاء</x-ui.button>
            <x-ui.button :flat="true" type="button" variant="danger" size="md" x-show="confirm.action === 'delete'" x-cloak @click="confirmAction()" x-bind:disabled="confirm.processing">
                <span x-show="!confirm.processing" class="inline-flex items-center gap-2"><x-icon name="trash" class="h-4 w-4" /><span>تأكيد الحذف</span></span>
                <span x-show="confirm.processing" x-cloak class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /><span>جار الحذف...</span></span>
            </x-ui.button>
            <x-ui.button :flat="true" type="button" variant="danger" size="md" x-show="confirm.action === 'force-delete'" x-cloak @click="confirmAction()" x-bind:disabled="confirm.processing">
                <span x-show="!confirm.processing" class="inline-flex items-center gap-2"><x-icon name="trash" class="h-4 w-4" /><span>تأكيد الحذف النهائي</span></span>
                <span x-show="confirm.processing" x-cloak class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /><span>جار الحذف النهائي...</span></span>
            </x-ui.button>
            <x-ui.button :flat="true" type="button" size="md" x-show="confirm.action === 'restore'" x-cloak @click="confirmAction()" x-bind:disabled="confirm.processing">
                <span x-show="!confirm.processing" class="inline-flex items-center gap-2"><x-icon name="rotate-ccw" class="h-4 w-4" /> تأكيد الاستعادة</span>
                <span x-show="confirm.processing" x-cloak class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /> جار الاستعادة...</span>
            </x-ui.button>
        </x-slot:actions>
    </x-dashboard.confirmation-dialog>
</div>
