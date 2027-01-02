<div
    x-data="{
        confirm: { open: false, processing: false },
        closeConfirm() {
            if (! this.confirm.processing) {
                this.confirm.open = false;
            }
        },
        async confirmSubmit() {
            if (this.confirm.processing) {
                return;
            }

            this.confirm.processing = true;

            try {
                await $wire.submit();
            } finally {
                this.confirm.processing = false;
                this.closeConfirm();
            }
        },
    }"
    @keydown.escape.window="closeConfirm()"
    class="min-w-0"
>
    @php($details = $this->details)
    <x-ui.card :flat="true" class="min-w-0 p-5 sm:p-6">
        <div class="flex items-start justify-between gap-3">
            <h2 class="text-sm font-bold text-foreground">الاستردادات</h2>
            <div class="text-end">
                <span class="block text-[11px] text-muted-foreground">{{ $details['payment']->refunds->count() }} عملية</span>
                <span class="mt-0.5 block text-[11px] font-medium text-muted-foreground">المتبقي: {{ number_format($details['refundableAmount'] / 100, 2) }} {{ $details['payment']->currency }}</span>
            </div>
        </div>

        @error('refund')
            <p class="mt-3 rounded-xl border border-destructive/30 bg-destructive/5 px-3 py-2 text-xs leading-5 text-destructive">{{ $message }}</p>
        @enderror
        @error('idempotencyKey')
            <p class="mt-3 rounded-xl border border-destructive/30 bg-destructive/5 px-3 py-2 text-xs leading-5 text-destructive">{{ $message }}</p>
        @enderror

        @forelse ($details['payment']->refunds as $refund)
            <div wire:key="payment-detail-refund-{{ $refund->id }}" class="mt-3 rounded-xl border border-border bg-background/40 p-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-sm font-bold tabular-nums text-foreground" dir="auto">{{ number_format($refund->amount / 100, 2) }} {{ $refund->currency }}</span>
                    <x-ui.status-badge :status="$refund->status->value" />
                </div>
                <p class="mt-2 break-all text-xs text-muted-foreground" dir="ltr">{{ $refund->gateway_refund_id ?? '—' }}</p>
                @if ($refund->reason)
                    <p class="mt-1 break-words text-[11px] text-muted-foreground">{{ $refund->reason }}</p>
                @endif
                <p class="mt-1 text-[11px] text-muted-foreground">أُنشئ في {{ $refund->created_at?->locale('ar')->translatedFormat('j F Y، H:i') }}</p>

                @if (! $refund->trashed() && $refund->status === \App\Enums\RefundStatus::Processing)
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-border/70 pt-3">
                        @if (filled($refund->gateway_refund_id))
                            <p class="text-[11px] leading-5 text-muted-foreground">لم تتأكد النتيجة النهائية بعد. يمكنك التحقق من حالة الاسترداد لدى مزود الدفع.</p>
                            <x-ui.button
                                :flat="true"
                                type="button"
                                variant="secondary"
                                size="sm"
                                wire:click="verifyRefund('{{ $refund->getKey() }}')"
                                wire:loading.attr="disabled"
                                wire:target="verifyRefund('{{ $refund->getKey() }}')"
                                aria-label="التحقق من حالة الاسترداد {{ $refund->gateway_refund_id }}"
                            >
                                <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="verifyRefund('{{ $refund->getKey() }}')" class="inline-flex items-center gap-2"><x-icon name="refresh" class="h-4 w-4" /> التحقق من الحالة</span>
                                <span wire:loading.inline-flex wire:target="verifyRefund('{{ $refund->getKey() }}')" class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /> جار التحقق...</span>
                            </x-ui.button>
                        @else
                            <p class="text-[11px] leading-5 text-muted-foreground">{{ __('payments.refund_verification_no_reference') }}</p>
                        @endif
                    </div>
                @endif
            </div>
        @empty
            <p class="mt-3 text-xs text-muted-foreground">لا توجد استردادات مسجلة لهذه العملية.</p>
        @endforelse

        @if ($details['canRefund'])
            <form id="refund-form" @submit.prevent class="mt-4 space-y-3 border-t border-border pt-4">
                <input type="hidden" name="idempotency_key" wire:model="idempotencyKey">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="grid min-w-0 gap-1.5">
                        <label for="refund_amount" class="text-[11px] font-semibold text-muted-foreground">مبلغ الاسترداد ({{ $details['payment']->currency }})</label>
                        <x-ui.input
                            id="refund_amount"
                            name="amount"
                            wire:model="amount"
                            inputmode="decimal"
                            placeholder="0.00"
                            dir="ltr"
                            :error="$errors->has('amount')"
                        />
                        @error('amount') <p class="text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid min-w-0 gap-1.5">
                        <label for="refund_reason" class="text-[11px] font-semibold text-muted-foreground">السبب (اختياري)</label>
                        <x-ui.input
                            id="refund_reason"
                            name="reason"
                            wire:model="reason"
                            maxlength="500"
                            placeholder="سبب الاسترداد"
                            :error="$errors->has('reason')"
                        />
                        @error('reason') <p class="text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
                    </div>
                </div>
                <p class="text-[11px] leading-5 text-muted-foreground">سيتم إرسال طلب الاسترداد إلى مزود الدفع الأصلي، ولن تتغير حالة الدفع إلا بعد تأكيد المزود.</p>
                <x-ui.button :flat="true" type="button" variant="danger" size="md" @click="confirm.open = true">
                    <x-icon name="rotate-ccw" class="h-4 w-4" /> استرداد مبلغ
                </x-ui.button>
            </form>

            <x-dashboard.confirmation-dialog title-id="refund-confirm-title">
                <h3 id="refund-confirm-title" class="text-base font-bold text-foreground">تأكيد الاسترداد</h3>
                <p class="mt-2 text-sm leading-6 text-muted-foreground">
                    سيتم إرسال طلب استرداد للدفعة
                    <span class="font-semibold text-foreground" dir="ltr">{{ $details['payment']->payment_number }}</span>.
                    المبلغ الأقصى المتبقي للاسترداد هو
                    <span class="font-semibold text-foreground">{{ number_format($details['refundableAmount'] / 100, 2) }} {{ $details['payment']->currency }}</span>.
                    لا يمكن التراجع عن العملية بعد تأكيدها.
                </p>

                <x-slot:actions>
                    <x-ui.button :flat="true" type="button" variant="secondary" size="md" @click="closeConfirm()" x-bind:disabled="confirm.processing">إلغاء</x-ui.button>
                    <x-ui.button :flat="true" type="button" variant="danger" size="md" @click="confirmSubmit()" wire:loading.attr="disabled" wire:target="submit" x-bind:disabled="confirm.processing">
                        <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="submit" class="inline-flex items-center gap-2"><x-icon name="rotate-ccw" class="h-4 w-4" /> تأكيد الاسترداد</span>
                        <span wire:loading.inline-flex wire:target="submit" class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /> جار تنفيذ الاسترداد...</span>
                    </x-ui.button>
                </x-slot:actions>
            </x-dashboard.confirmation-dialog>
        @else
            <p class="mt-4 border-t border-border pt-4 text-xs leading-5 text-muted-foreground">
                {{ $details['refundableAmount'] <= 0 ? 'لا يتوفر مبلغ متبقٍ للاسترداد حالياً.' : 'لا يتوفر خيار الاسترداد لهذه الدفعة حالياً.' }}
            </p>
        @endif
    </x-ui.card>
</div>
