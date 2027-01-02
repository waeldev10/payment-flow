<div
    x-data="{
        tab: $wire.entangle('tab').live,
        pending: { status: @js($this->status), gateway: @js($this->gateway), eventType: @js($this->eventType) },
        applying: false,
        clearing: false,
        confirm: { open: false, action: null, id: null, name: '', processing: false },
        async applyFilters() {
            if (this.applying) {
                return;
            }

            this.applying = true;

            try {
                await $wire.applyFilters(this.pending.status, this.pending.gateway, this.pending.eventType);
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
                this.pending = { status: '', gateway: '', eventType: '' };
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
                    await $wire.deleteEvent(this.confirm.id);
                } else if (this.confirm.action === 'restore') {
                    await $wire.restoreEvent(this.confirm.id);
                } else if (this.confirm.action === 'force-delete') {
                    await $wire.forceDeleteEvent(this.confirm.id);
                }
            } finally {
                this.confirm.processing = false;
                this.closeConfirm();
            }
        },
    }"
    @webhook-action-requested.window="openConfirm($event.detail)"
    @keydown.escape.window="closeConfirm()"
    class="space-y-4"
>
@php
    $eventTypeOptions = \App\Models\WebhookEvent::eventTypeLabels();

    if ($this->eventType !== '' && ! array_key_exists($this->eventType, $eventTypeOptions)) {
        $eventTypeOptions[$this->eventType] = \App\Models\WebhookEvent::eventTypeLabel($this->eventType);
    }
@endphp
    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <x-dashboard.stat-card title="كل الأحداث" :value="$this->statistics['total']" icon="activity" hint="باستثناء المحذوفة" />
        <x-dashboard.stat-card title="تمت معالجتها" :value="$this->statistics['processed']" icon="check-circle" trend-tone="success" />
        <x-dashboard.stat-card title="فشلت" :value="$this->statistics['failed']" icon="x-circle" trend-tone="danger" />
        <x-dashboard.stat-card title="أحداث أعيدت معالجتها" :value="$this->statistics['retried']" icon="refresh-cw" trend-tone="warning" />
    </div>

    <div class="grid w-full grid-cols-2 gap-1 rounded-xl border border-border bg-surface p-1 sm:w-80" role="tablist" aria-label="قوائم أحداث الويب هوك">
        <button
            type="button"
            @click="if (tab !== 'active') tab = 'active'"
            role="tab"
            :aria-selected="tab === 'active' ? 'true' : 'false'"
            :class="tab === 'active' ? 'bg-primary text-primary-foreground ring-1 ring-inset ring-accent/40' : 'text-muted-foreground hover:bg-muted hover:text-foreground'"
            class="w-full rounded-lg px-3 py-2 text-center text-xs font-semibold transition-colors"
        >
            جميع الأحداث
        </button>
        <button
            type="button"
            @click="if (tab !== 'deleted') tab = 'deleted'"
            role="tab"
            :aria-selected="tab === 'deleted' ? 'true' : 'false'"
            :class="tab === 'deleted' ? 'bg-primary text-primary-foreground ring-1 ring-inset ring-accent/40' : 'text-muted-foreground hover:bg-muted hover:text-foreground'"
            class="w-full rounded-lg px-3 py-2 text-center text-xs font-semibold transition-colors"
        >
            الأحداث المحذوفة
        </button>
    </div>

    @if ($tab === 'deleted')
        <p class="rounded-xl border border-border bg-surface px-4 py-3 text-xs leading-5 text-muted-foreground">
            تعرض هذه القائمة أحداث الويب هوك المحذوفة فقط. استعادة الحدث تعيده إلى سجل الأحداث، أما الحذف النهائي فيُمنع إذا كان الحدث مرتبطاً بمحاولة دفع أو استرداد حفاظاً على السجل التدقيقي.
        </p>
    @endif

    <p class="rounded-xl border border-border bg-surface px-4 py-3 text-xs leading-5 text-muted-foreground">تُحفظ عمليات التسليم المتكررة للحدث نفسه كسجل واحد وفق معرّف البوابة والحدث، ولا تُكرر آثار الدفع. يوضح عدّاد المحاولات أدناه محاولات المعالجة الفعلية.</p>

    <x-ui.card :flat="true" class="p-4 sm:p-5">
        <div class="space-y-4">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                <div class="min-w-0 flex-1">
                    <label for="webhook_search" class="sr-only">البحث في أحداث الويب هوك</label>
                    <x-ui.search-input
                        id="webhook_search"
                        name="q"
                        wire:model.live.debounce.450ms="search"
                        placeholder="معرّف الحدث أو النوع أو الدفع أو الطلب..."
                    />
                    @error('search') <p class="mt-1 text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
                </div>

                <x-ui.button type="button" variant="secondary" size="md">
                    <x-icon name="search" class="h-4 w-4" /> بحث
                </x-ui.button>
            </div>

            <div class="border-t border-border pt-4">
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-[repeat(3,minmax(0,1fr))_auto] xl:items-end">
                    <div class="grid min-w-0 gap-1.5">
                        <label for="webhook_status" class="text-[11px] font-semibold text-muted-foreground">حالة المعالجة</label>
                        <x-ui.select
                            id="webhook_status"
                            x-model="pending.status"
                            :value="$this->status"
                            :options="[
                                '' => 'كل حالات المعالجة',
                                'pending' => 'بانتظار المعالجة',
                                'processing' => 'قيد المعالجة',
                                'processed' => 'تمت المعالجة',
                                'failed' => 'فاشلة',
                                'ignored' => 'تم تجاهلها',
                            ]"
                            class="w-full"
                            aria-label="حالة معالجة حدث الويب هوك"
                        />
                    </div>

                    <div class="grid min-w-0 gap-1.5">
                        <label for="webhook_gateway" class="text-[11px] font-semibold text-muted-foreground">البوابة</label>
                        <x-ui.select
                            id="webhook_gateway"
                            x-model="pending.gateway"
                            :value="$this->gateway"
                            :options="['' => 'كل البوابات'] + $this->gateways->mapWithKeys(fn ($gateway) => [(string) $gateway->getKey() => $gateway->name])->toArray()"
                            class="w-full"
                            aria-label="بوابة حدث الويب هوك"
                        />
                    </div>

                    <div class="grid min-w-0 gap-1.5">
                        <label for="webhook_event_type" class="text-[11px] font-semibold text-muted-foreground">نوع الحدث</label>
                        <x-ui.select
                            id="webhook_event_type"
                            x-model="pending.eventType"
                            :value="$this->eventType"
                            :options="$eventTypeOptions"
                            placeholder="اختر نوع الحدث"
                            class="w-full"
                            aria-label="نوع حدث الويب هوك"
                        />
                    </div>

                    <div class="flex flex-wrap items-center gap-2 sm:col-span-2 xl:col-span-1 xl:self-end">
                        <x-ui.button :flat="true" type="button" variant="accent" size="md" @click="applyFilters()" wire:loading.attr="disabled" x-bind:disabled="applying" wire:target="applyFilters">
                            <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="applyFilters" class="inline-flex items-center gap-2"><x-icon name="filter" class="h-4 w-4" /> تصفية</span>
                            <span wire:loading.inline-flex wire:target="applyFilters" class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /> جار التصفية...</span>
                        </x-ui.button>
                        <x-ui.button :flat="true" type="button" @click="clearFilters()" wire:loading.attr="disabled" x-bind:disabled="clearing" wire:target="clearFilters" variant="ghost" size="md" x-show="$wire.search !== '' || pending.status !== '' || pending.gateway !== '' || pending.eventType !== ''" x-cloak>
                            <x-icon name="x" class="h-4 w-4" /> مسح
                        </x-ui.button>
                    </div>
                </div>

                @error('status') <p class="mt-1 text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
                @error('gateway') <p class="mt-1 text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
                @error('event_type') <p class="mt-1 text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror

                <p class="mt-3 text-[11px] leading-5 text-muted-foreground"><span class="font-semibold text-foreground">نوع الحدث:</span> نوع الإشعار الذي ترسله بوابة الدفع، ويحدد الحدث الذي وقع لدى مزود الدفع، مثل اكتمال جلسة الدفع أو فشلها أو انتهاء صلاحيتها.</p>
            </div>
        </div>
    </x-ui.card>

    <x-ui.card :flat="true" class="overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
            <div class="min-w-0">
                <h2 class="text-sm font-bold text-foreground">{{ $tab === 'deleted' ? 'أحداث الويب هوك المحذوفة' : 'سجل الأحداث' }}</h2>
                <p class="mt-0.5 text-xs text-muted-foreground">عرض {{ $this->events->count() }} من أصل {{ $this->events->total() }} حدث.</p>
            </div>
            <span wire:loading.inline-flex wire:target="search,applyFilters,clearFilters,deleteEvent,restoreEvent,forceDeleteEvent,gotoPage,previousPage,nextPage" class="items-center gap-2 text-xs text-muted-foreground"><x-ui.spinner class="h-3.5 w-3.5" /> جار التحديث...</span>
        </div>

        @php
            $hasActiveSearch = $this->search !== '';
            $hasActiveFilters = $this->status !== '' || $this->gateway !== '' || $this->eventType !== '';
            $hasActiveQuery = $hasActiveSearch || $hasActiveFilters;
        @endphp

        @if ($this->events->isEmpty())
            <x-ui.empty-state
                class="m-4"
                icon="activity"
                :title="$hasActiveQuery ? ($tab === 'deleted' ? 'لا توجد أحداث محذوفة مطابقة' : 'لا توجد أحداث ويب هوك مطابقة') : ($tab === 'deleted' ? 'لا توجد أحداث ويب هوك محذوفة' : 'لا توجد أحداث ويب هوك')"
                :description="$tab === 'deleted' ? 'ستظهر هنا أحداث الويب هوك التي نُقلت إلى المحذوفات.' : 'ستظهر الأحداث المستلمة من بوابات الدفع هنا.'"
            />
        @else
            <div class="overflow-x-auto border-t border-border">
                <table class="w-full min-w-[60rem] border-separate border-spacing-0 text-center text-sm">
                    <thead>
                        <tr>
                            @foreach ($tab === 'deleted'
                                ? ['البوابة', 'نوع الحدث', 'الحالة', 'السجل المرتبط', 'تاريخ الحذف', 'الإجراءات']
                                : ['البوابة', 'نوع الحدث', 'الحالة', 'الدفع المرتبط', 'وقت الاستلام', 'وقت المعالجة', 'الإجراءات'] as $heading)
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-3 py-4 text-center text-[11px] font-bold text-muted-foreground">{{ $heading }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->events as $event)
                            <tr wire:key="{{ $tab === 'deleted' ? 'trashed-webhook-' : 'webhook-' }}{{ $event->id }}" class="border-b border-border/70 transition-colors last:border-0 hover:bg-muted/40">
                                <td class="px-3 py-3 align-top font-semibold text-foreground">{{ $event->gateway?->name ?? '—' }}</td>
                                <td class="px-3 py-3 align-top">
                                    <span class="block text-xs font-semibold text-foreground">{{ \App\Models\WebhookEvent::eventTypeLabel($event->event_type) }}</span>
                                    <span class="mt-0.5 block break-all text-[11px] text-muted-foreground" dir="ltr">{{ $event->event_type }}</span>
                                    @if ($tab === 'deleted')
                                        <span class="mt-0.5 block break-all text-[11px] text-muted-foreground" dir="ltr">{{ $event->event_id }}</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3 align-top"><x-ui.status-badge :status="$event->status->value" /></td>
                                @if ($tab === 'deleted')
                                    <td class="px-3 py-3 align-top text-xs text-foreground">
                                        @if ($event->paymentAttempt?->payment)
                                            <span class="block break-all font-semibold text-foreground" dir="ltr">{{ $event->paymentAttempt->payment->payment_number }} · #{{ $event->paymentAttempt->attempt_number }}</span>
                                            @if ($event->paymentAttempt->payment->order)
                                                <span class="mt-0.5 block break-all text-[11px] text-muted-foreground" dir="ltr">{{ $event->paymentAttempt->payment->order->order_number }}</span>
                                            @endif
                                            @if ($event->paymentAttempt->gateway_reference)
                                                <span class="mt-0.5 block break-all text-[11px] text-muted-foreground" dir="ltr">{{ $event->paymentAttempt->gateway_reference }}</span>
                                            @endif
                                        @elseif ($event->refund?->payment)
                                            <span class="block break-all font-semibold text-foreground" dir="ltr">{{ $event->refund->payment->payment_number }}</span>
                                            @if ($event->refund->payment->order)
                                                <span class="mt-0.5 block break-all text-[11px] text-muted-foreground" dir="ltr">{{ $event->refund->payment->order->order_number }}</span>
                                            @endif
                                            @if ($event->refund->gateway_refund_id)
                                                <span class="mt-0.5 block break-all text-[11px] text-muted-foreground" dir="ltr">{{ $event->refund->gateway_refund_id }}</span>
                                            @endif
                                        @else
                                            <span class="text-muted-foreground">غير مرتبط</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 align-top text-xs text-muted-foreground">{{ $event->deleted_at?->locale('ar')->translatedFormat('j F Y، H:i') ?? '—' }}</td>
                                @else
                                    <td class="px-3 py-3 align-top text-xs text-foreground">
                                        @if ($event->paymentAttempt?->payment)
                                            <a href="{{ route('dashboard.payments.show', $event->paymentAttempt->payment) }}" wire:navigate class="block break-all text-link hover:underline" dir="ltr">{{ $event->paymentAttempt->payment->payment_number }} · #{{ $event->paymentAttempt->attempt_number }}</a>
                                            @if ($event->paymentAttempt->payment->order)
                                                <a href="{{ route('dashboard.orders.show', $event->paymentAttempt->payment->order_id) }}" wire:navigate class="mt-0.5 block break-all text-[11px] text-muted-foreground hover:text-link hover:underline" dir="ltr">{{ $event->paymentAttempt->payment->order->order_number }}</a>
                                            @endif
                                            @if ($event->paymentAttempt->gateway_reference)
                                                <span class="mt-0.5 block break-all text-[11px] text-muted-foreground" dir="ltr">{{ $event->paymentAttempt->gateway_reference }}</span>
                                            @endif
                                        @elseif ($event->refund?->payment)
                                            <a href="{{ route('dashboard.payments.show', $event->refund->payment) }}" wire:navigate class="block break-all text-link hover:underline" dir="ltr">{{ $event->refund->payment->payment_number }}</a>
                                            @if ($event->refund->payment->order)
                                                <a href="{{ route('dashboard.orders.show', $event->refund->payment->order_id) }}" wire:navigate class="mt-0.5 block break-all text-[11px] text-muted-foreground hover:text-link hover:underline" dir="ltr">{{ $event->refund->payment->order->order_number }}</a>
                                            @endif
                                            @if ($event->refund->gateway_refund_id)
                                                <span class="mt-0.5 block break-all text-[11px] text-muted-foreground" dir="ltr">{{ $event->refund->gateway_refund_id }}</span>
                                            @endif
                                        @else
                                            <span class="text-muted-foreground">غير مرتبط</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 align-top text-xs text-muted-foreground">{{ $event->created_at?->locale('ar')->translatedFormat('j F Y، H:i') }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 align-top text-xs text-muted-foreground">{{ $event->processed_at?->locale('ar')->translatedFormat('j F Y، H:i') ?? '—' }}</td>
                                @endif
                                <td class="px-3 py-3 align-top">
                                    @if ($tab === 'deleted')
                                        <div class="flex flex-wrap items-center justify-center gap-1">
                                            <button
                                                type="button"
                                                @click="$dispatch('webhook-action-requested', { action: 'restore', id: @js($event->id), name: @js($event->event_id) })"
                                                class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-border hover:bg-muted hover:text-foreground"
                                                aria-label="استعادة الحدث {{ $event->event_id }}"
                                                title="استعادة"
                                            >
                                                <x-icon name="rotate-ccw" class="h-4 w-4" />
                                            </button>
                                            @if ($event->payment_attempt_id !== null || $event->refund_id !== null)
                                                <button
                                                    type="button"
                                                    disabled
                                                    aria-disabled="true"
                                                    aria-label="لا يمكن الحذف النهائي للحدث {{ $event->event_id }} لارتباطه بمحاولة دفع أو استرداد"
                                                    title="لا يمكن الحذف النهائي لارتباط الحدث بمحاولة دفع أو استرداد"
                                                    class="grid h-8 w-8 cursor-not-allowed place-items-center rounded-lg border border-transparent text-muted-foreground/40 opacity-50"
                                                >
                                                    <x-icon name="trash" class="h-4 w-4" />
                                                </button>
                                            @else
                                                <button
                                                    type="button"
                                                    @click="$dispatch('webhook-action-requested', { action: 'force-delete', id: @js($event->id), name: @js($event->event_id) })"
                                                    class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-destructive/75 transition-colors hover:border-destructive/20 hover:bg-destructive/10 hover:text-destructive"
                                                    aria-label="حذف الحدث {{ $event->event_id }} نهائياً"
                                                    title="حذف نهائي"
                                                >
                                                    <x-icon name="trash" class="h-4 w-4" />
                                                </button>
                                            @endif
                                        </div>
                                    @else
                                        <div class="flex flex-col items-center gap-1">
                                            <div class="flex items-center justify-center gap-1">
                                                <a href="{{ route('dashboard.gateways.webhooks.show', $event) }}" wire:navigate class="inline-grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-border hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring" aria-label="عرض تفاصيل الحدث {{ $event->event_id }}" title="عرض التفاصيل">
                                                    <x-icon name="eye" class="h-4 w-4" />
                                                </a>
                                                @if (! in_array($event->status->value, ['pending', 'processing'], true))
                                                    <button
                                                        type="button"
                                                        @click="$dispatch('webhook-action-requested', { action: 'delete', id: @js($event->id), name: @js($event->event_id) })"
                                                        class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-destructive/20 hover:bg-destructive/10 hover:text-destructive"
                                                        aria-label="حذف الحدث {{ $event->event_id }}"
                                                        title="حذف"
                                                    >
                                                        <x-icon name="trash" class="h-4 w-4" />
                                                    </button>
                                                @endif
                                            </div>
                                            @if ($event->attempts > 1)
                                                <span class="whitespace-nowrap text-[10px] text-warning">تكرار ×{{ $event->attempts }}</span>
                                            @endif
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($this->events->hasPages())<div>{{ $this->events->links('vendor.pagination.dashboard') }}</div>@endif
        @endif
    </x-ui.card>

    <x-dashboard.confirmation-dialog title-id="webhook-confirm-title">
        <h3 id="webhook-confirm-title" class="text-base font-bold text-foreground" x-text="confirm.action === 'delete' ? 'تأكيد حذف الحدث' : (confirm.action === 'force-delete' ? 'تأكيد الحذف النهائي للحدث' : 'تأكيد استعادة الحدث')"></h3>
        <p class="mt-2 text-xs leading-5 text-muted-foreground" x-text="confirm.action === 'delete' ? 'سيتم نقل حدث الويب هوك إلى قائمة الأحداث المحذوفة ويمكن استعادته لاحقاً.' : (confirm.action === 'force-delete' ? 'سيتم حذف سجل حدث الويب هوك نهائياً ولا يمكن التراجع عن هذا الإجراء.' : 'سيعود حدث الويب هوك إلى سجل الأحداث مع الاحتفاظ ببياناته.')"></p>
        <p x-show="confirm.action === 'force-delete'" x-cloak class="mt-2 rounded-lg border border-destructive/30 bg-destructive/5 p-2.5 text-xs font-semibold leading-5 text-destructive">
            لا يمكن الحذف النهائي إذا كان الحدث مرتبطاً بمحاولة دفع أو استرداد حفاظاً على السجل التدقيقي.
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
