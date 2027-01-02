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
            if (! this.confirm.processing) {
                this.confirm.open = false;
                this.confirm.action = null;
                this.confirm.id = null;
                this.confirm.name = '';
            }
        },
        async confirmAction() {
            if (! this.confirm.action || ! this.confirm.id || this.confirm.processing) {
                return;
            }

            this.confirm.processing = true;

            try {
                if (this.confirm.action === 'delete') {
                    await $wire.deleteRefund(this.confirm.id);
                } else if (this.confirm.action === 'restore') {
                    await $wire.restoreRefund(this.confirm.id);
                } else if (this.confirm.action === 'force-delete') {
                    await $wire.forceDeleteRefund(this.confirm.id);
                }
            } finally {
                this.confirm.processing = false;
                this.closeConfirm();
            }
        },
    }"
    @refund-action-requested.window="openConfirm($event.detail)"
    @keydown.escape.window="closeConfirm()"
    class="space-y-4"
>
    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <x-dashboard.stat-card title="إجمالي الاستردادات" :value="$this->statistics['total']" icon="rotate-ccw" hint="باستثناء المحذوفة" />
        <x-dashboard.stat-card title="قيد المعالجة" :value="$this->statistics['processing']" icon="clock" trend-tone="warning" />
        <x-dashboard.stat-card title="ناجحة" :value="$this->statistics['succeeded']" icon="check-circle" trend-tone="success" />
        <x-dashboard.stat-card title="فاشلة" :value="$this->statistics['failed']" icon="x-circle" trend-tone="danger" />
    </div>

    <div class="grid w-full grid-cols-2 gap-1 rounded-xl border border-border bg-surface p-1 sm:w-80" role="tablist" aria-label="قوائم الاستردادات">
        <button
            type="button"
            @click="if (tab !== 'active') tab = 'active'"
            role="tab"
            :aria-selected="tab === 'active' ? 'true' : 'false'"
            :class="tab === 'active' ? 'bg-primary text-primary-foreground ring-1 ring-inset ring-accent/40' : 'text-muted-foreground hover:bg-muted hover:text-foreground'"
            class="w-full rounded-lg px-3 py-2 text-center text-xs font-semibold transition-colors"
        >
            جميع الاستردادات
        </button>
        <button
            type="button"
            @click="if (tab !== 'deleted') tab = 'deleted'"
            role="tab"
            :aria-selected="tab === 'deleted' ? 'true' : 'false'"
            :class="tab === 'deleted' ? 'bg-primary text-primary-foreground ring-1 ring-inset ring-accent/40' : 'text-muted-foreground hover:bg-muted hover:text-foreground'"
            class="w-full rounded-lg px-3 py-2 text-center text-xs font-semibold transition-colors"
        >
            الاستردادات المحذوفة
        </button>
    </div>

    @if ($tab === 'deleted')
        <p class="rounded-xl border border-border bg-surface px-4 py-3 text-xs leading-5 text-muted-foreground">
            تعرض هذه القائمة الاستردادات المحذوفة فقط. استعادة الاسترداد تعيده إلى قائمة الاستردادات مع الاحتفاظ بسجله، أما الحذف النهائي فيُمنع للاسترداد الناجح أو المرتبط بأحداث ويب هوك محفوظة، حفاظاً على السجل المالي ومنع تكرار المعالجة.
        </p>
    @endif

    <x-ui.card :flat="true" class="p-4 sm:p-5">
        <div class="space-y-4">
            <div class="min-w-0">
                <label for="refund_search" class="sr-only">البحث في الاستردادات</label>
                <x-ui.search-input id="refund_search" name="refund_search" wire:model.live.debounce.450ms="search" placeholder="ابحث بمرجع الاسترداد أو رقم الدفع أو الطلب أو العميل أو السبب..." />
                @error('search') <p class="mt-1 text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
            </div>

            <div class="border-t border-border pt-4">
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-[repeat(4,minmax(0,1fr))_auto] xl:items-end">
                    <div class="grid min-w-0 gap-1.5">
                        <label for="refund_status" class="text-[11px] font-semibold text-muted-foreground">حالة الاسترداد</label>
                        <x-ui.select
                            id="refund_status"
                            x-model="pending.status"
                            :value="$status"
                            :options="['' => 'جميع الحالات', 'pending' => 'قيد الانتظار', 'processing' => 'قيد المعالجة', 'succeeded' => 'ناجح', 'failed' => 'فشل', 'cancelled' => 'ملغي']"
                            class="w-full"
                            aria-label="حالة الاسترداد"
                        />
                    </div>

                    <div class="grid min-w-0 gap-1.5">
                        <label for="refund_gateway" class="text-[11px] font-semibold text-muted-foreground">البوابة</label>
                        <x-ui.select
                            id="refund_gateway"
                            x-model="pending.gateway"
                            :value="$gateway"
                            :options="['' => 'جميع البوابات'] + $this->gateways->mapWithKeys(fn ($gateway) => [(string) $gateway->getKey() => $gateway->name])->toArray()"
                            class="w-full"
                            aria-label="بوابة الدفع"
                        />
                    </div>

                    <div class="min-w-0">
                        <x-ui.date-input
                            id="refunds_from"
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
                            id="refunds_to"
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
                <h2 class="text-sm font-bold text-foreground">{{ $tab === 'deleted' ? 'الاستردادات المحذوفة' : 'سجل الاستردادات' }}</h2>
                <p class="mt-0.5 text-xs text-muted-foreground">عرض {{ $this->refunds->count() }} من أصل {{ $this->refunds->total() }} عملية استرداد.</p>
            </div>
            <span wire:loading.inline-flex wire:target="search,applyFilters,clearFilters,deleteRefund,restoreRefund,forceDeleteRefund,gotoPage,previousPage,nextPage" class="items-center gap-2 text-xs text-muted-foreground"><x-ui.spinner class="h-3.5 w-3.5" /> جار التحديث...</span>
        </div>

        @php
            $hasActiveQuery = $search !== '' || $status !== '' || $gateway !== '' || $dateFrom !== '' || $dateTo !== '';
        @endphp

        @if ($this->refunds->isEmpty())
            <x-ui.empty-state
                class="m-4"
                :icon="$tab === 'deleted' ? 'trash' : 'rotate-ccw'"
                :title="$hasActiveQuery ? ($tab === 'deleted' ? 'لا توجد استردادات محذوفة مطابقة' : 'لا توجد استردادات مطابقة') : ($tab === 'deleted' ? 'لا توجد استردادات محذوفة' : 'لا توجد استردادات')"
                :description="$tab === 'deleted' ? 'ستظهر هنا الاستردادات التي نُقلت إلى المحذوفات.' : ($hasActiveQuery ? 'جرّب تعديل معايير البحث أو مسح التصفية.' : 'ستظهر هنا طلبات الاسترداد بعد إنشائها من صفحة تفاصيل الدفع.')"
            />
        @else
            <div class="overflow-x-auto border-t border-border">
                <table class="w-full min-w-[64rem] border-separate border-spacing-0 text-center text-sm">
                    <thead>
                        <tr>
                            @foreach ($tab === 'deleted'
                                ? ['الاسترداد', 'الدفع / الطلب', 'العميل', 'المبلغ', 'البوابة', 'الحالة', 'تاريخ الحذف', 'الإجراءات']
                                : ['الاسترداد', 'الدفع / الطلب', 'العميل', 'المبلغ', 'البوابة', 'الحالة', 'التواريخ', 'الإجراءات'] as $heading)
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-3 py-4 text-center text-[11px] font-bold text-muted-foreground">{{ $heading }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->refunds as $refund)
                            @php
                                $refundIdentifier = $refund->gateway_refund_id ?? $refund->getKey();
                                $blocksForceDelete = $refund->status === \App\Enums\RefundStatus::Succeeded
                                    || (bool) ($refund->has_webhook_events ?? false)
                                    || ! in_array($refund->status->value, ['failed', 'cancelled'], true);
                                $forceDeleteTitle = match (true) {
                                    $refund->status === \App\Enums\RefundStatus::Succeeded => 'لا يمكن الحذف النهائي للاسترداد الناجح حفاظاً على السجل المالي',
                                    (bool) ($refund->has_webhook_events ?? false) => 'لا يمكن الحذف النهائي لوجود أحداث ويب هوك محفوظة',
                                    default => 'لا يمكن الحذف النهائي إلا لاسترداد فاشل أو ملغي',
                                };
                            @endphp
                            <tr wire:key="{{ $tab === 'deleted' ? 'trashed-refund-' : 'admin-refund-' }}{{ $refund->id }}" class="border-b border-border/70 transition-colors last:border-0 hover:bg-muted/40">
                                <td class="px-3 py-3 align-top">
                                    <span class="block break-all font-semibold text-foreground" dir="ltr">{{ $refundIdentifier }}</span>
                                    @if ($refund->reason)
                                        <span class="mt-1 block max-w-[16rem] whitespace-normal break-words text-xs text-muted-foreground">{{ $refund->reason }}</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3 align-top">
                                    @if ($refund->payment)
                                        @if ($tab === 'active' && ! $refund->payment->trashed())
                                            <a href="{{ route('dashboard.payments.show', $refund->payment) }}" wire:navigate class="block break-all font-bold text-link hover:underline" dir="ltr">{{ $refund->payment->payment_number }}</a>
                                        @else
                                            <span class="block break-all font-bold text-foreground" dir="ltr">{{ $refund->payment->payment_number }}</span>
                                        @endif
                                        @if ($refund->payment->order)
                                            @if ($tab === 'active' && ! $refund->payment->order->trashed())
                                                <a href="{{ route('dashboard.orders.show', $refund->payment->order) }}" wire:navigate class="mt-1 block break-all text-xs text-muted-foreground hover:text-link hover:underline" dir="ltr">{{ $refund->payment->order->order_number }}</a>
                                            @else
                                                <span class="mt-1 block break-all text-xs text-muted-foreground" dir="ltr">{{ $refund->payment->order->order_number }}</span>
                                            @endif
                                        @endif
                                    @else
                                        <span class="text-muted-foreground">—</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3 align-top">
                                    <span class="block break-words font-semibold text-foreground">{{ $refund->payment?->order?->user?->name ?? 'مستخدم محذوف' }}</span>
                                    <span class="mt-0.5 block break-all text-xs text-muted-foreground" dir="ltr">{{ $refund->payment?->order?->customer_email ?? '—' }}</span>
                                </td>
                                <td class="whitespace-nowrap px-3 py-3 align-top font-bold tabular-nums text-foreground" dir="auto">{{ number_format($refund->amount / 100, 2) }} {{ $refund->currency }}</td>
                                <td class="px-3 py-3 align-top text-sm text-foreground">{{ $refund->paymentAttempt?->gateway?->name ?? '—' }}</td>
                                <td class="px-3 py-3 align-top"><x-ui.status-badge :status="$refund->status->value" /></td>
                                @if ($tab === 'deleted')
                                    <td class="whitespace-nowrap px-3 py-3 align-top text-xs text-muted-foreground">{{ $refund->deleted_at?->locale('ar')->translatedFormat('j F Y، H:i') ?? '—' }}</td>
                                @else
                                    <td class="whitespace-nowrap px-3 py-3 align-top text-xs text-muted-foreground">
                                        <span class="block">إنشاء: {{ $refund->created_at?->locale('ar')->translatedFormat('j F Y، H:i') ?? '—' }}</span>
                                        <span class="mt-0.5 block">معالجة: {{ $refund->processed_at?->locale('ar')->translatedFormat('j F Y، H:i') ?? '—' }}</span>
                                    </td>
                                @endif
                                <td class="px-3 py-3 align-top">
                                    @if ($tab === 'deleted')
                                        <div class="flex flex-wrap items-center justify-center gap-1">
                                            <button
                                                type="button"
                                                @click="$dispatch('refund-action-requested', { action: 'restore', id: @js($refund->id), name: @js($refundIdentifier) })"
                                                class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-border hover:bg-muted hover:text-foreground"
                                                aria-label="استعادة الاسترداد {{ $refundIdentifier }}"
                                                title="استعادة"
                                            >
                                                <x-icon name="rotate-ccw" class="h-4 w-4" />
                                            </button>
                                            @if ($blocksForceDelete)
                                                <button
                                                    type="button"
                                                    disabled
                                                    aria-disabled="true"
                                                    aria-label="لا يمكن الحذف النهائي للاسترداد {{ $refundIdentifier }}"
                                                    title="{{ $forceDeleteTitle }}"
                                                    class="grid h-8 w-8 cursor-not-allowed place-items-center rounded-lg border border-transparent text-muted-foreground/40 opacity-50"
                                                >
                                                    <x-icon name="trash" class="h-4 w-4" />
                                                </button>
                                            @else
                                                <button
                                                    type="button"
                                                    @click="$dispatch('refund-action-requested', { action: 'force-delete', id: @js($refund->id), name: @js($refundIdentifier) })"
                                                    class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-destructive/75 transition-colors hover:border-destructive/20 hover:bg-destructive/10 hover:text-destructive"
                                                    aria-label="حذف الاسترداد {{ $refundIdentifier }} نهائياً"
                                                    title="حذف نهائي"
                                                >
                                                    <x-icon name="trash" class="h-4 w-4" />
                                                </button>
                                            @endif
                                        </div>
                                    @else
                                        <div class="flex flex-wrap items-center justify-center gap-1">
                                            @if ($refund->payment && ! $refund->payment->trashed())
                                                <a href="{{ route('dashboard.payments.show', $refund->payment) }}" wire:navigate class="inline-grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-border hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring" aria-label="عرض الدفعة المرتبطة بالاسترداد {{ $refundIdentifier }}" title="عرض تفاصيل الدفعة">
                                                    <x-icon name="eye" class="h-4 w-4" />
                                                </a>
                                            @endif
                                            @if (in_array($refund->status->value, ['succeeded', 'failed', 'cancelled'], true))
                                                <button
                                                    type="button"
                                                    @click="$dispatch('refund-action-requested', { action: 'delete', id: @js($refund->id), name: @js($refundIdentifier) })"
                                                    class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-destructive/20 hover:bg-destructive/10 hover:text-destructive"
                                                    aria-label="حذف الاسترداد {{ $refundIdentifier }}"
                                                    title="حذف"
                                                >
                                                    <x-icon name="trash" class="h-4 w-4" />
                                                </button>
                                            @endif
                                            @if (! $refund->payment || $refund->payment->trashed())
                                                @if (! in_array($refund->status->value, ['succeeded', 'failed', 'cancelled'], true))
                                                    <span class="text-muted-foreground">—</span>
                                                @endif
                                            @endif
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($this->refunds->hasPages()) <div>{{ $this->refunds->links('vendor.pagination.dashboard') }}</div> @endif
        @endif
    </x-ui.card>

    <x-dashboard.confirmation-dialog title-id="refund-confirm-title">
        <h3 id="refund-confirm-title" class="text-base font-bold text-foreground" x-text="confirm.action === 'delete' ? 'تأكيد حذف الاسترداد' : (confirm.action === 'force-delete' ? 'تأكيد الحذف النهائي للاسترداد' : 'تأكيد استعادة الاسترداد')"></h3>
        <p class="mt-2 text-xs leading-5 text-muted-foreground" x-text="confirm.action === 'delete' ? 'سيتم نقل الاسترداد إلى قائمة المحذوفات ويمكن استعادته لاحقاً مع الاحتفاظ بسجله.' : (confirm.action === 'force-delete' ? 'سيتم حذف سجل الاسترداد نهائياً ولا يمكن التراجع عن هذا الإجراء.' : 'سيعود الاسترداد إلى قائمة الاستردادات مع الاحتفاظ بجميع سجلاته.')"></p>
        <p x-show="confirm.action === 'force-delete'" x-cloak class="mt-2 rounded-lg border border-destructive/30 bg-destructive/5 p-2.5 text-xs font-semibold leading-5 text-destructive">
            لا يمكن الحذف النهائي للاسترداد الناجح أو المرتبط بأحداث ويب هوك محفوظة.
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
