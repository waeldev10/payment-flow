<div
    x-data="{
        pending: { status: @js($this->status), gateway: @js($this->gateway), eventType: @js($this->eventType) },
        applying: false,
        clearing: false,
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
    }"
    class="space-y-4"
>
@php
    $eventTypeOptions = \App\Models\WebhookEvent::eventTypeLabels();

    if ($this->eventType !== '' && ! array_key_exists($this->eventType, $eventTypeOptions)) {
        $eventTypeOptions[$this->eventType] = \App\Models\WebhookEvent::eventTypeLabel($this->eventType);
    }
@endphp
    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <x-dashboard.stat-card title="كل الأحداث" :value="$this->statistics['total']" icon="activity" />
        <x-dashboard.stat-card title="تمت معالجتها" :value="$this->statistics['processed']" icon="check-circle" trend-tone="success" />
        <x-dashboard.stat-card title="فشلت" :value="$this->statistics['failed']" icon="x-circle" trend-tone="danger" />
        <x-dashboard.stat-card title="أحداث أعيدت معالجتها" :value="$this->statistics['retried']" icon="refresh-cw" trend-tone="warning" />
    </div>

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
                <h2 class="text-sm font-bold text-foreground">سجل الأحداث</h2>
                <p class="mt-0.5 text-xs text-muted-foreground">عرض {{ $this->events->count() }} من أصل {{ $this->events->total() }} حدث.</p>
            </div>
            <span wire:loading.inline-flex wire:target="search,applyFilters,clearFilters,gotoPage,previousPage,nextPage" class="items-center gap-2 text-xs text-muted-foreground"><x-ui.spinner class="h-3.5 w-3.5" /> جار التحديث...</span>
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
                :title="$hasActiveQuery ? 'لا توجد أحداث ويب هوك مطابقة' : 'لا توجد أحداث ويب هوك'"
                :description="$hasActiveQuery ? 'جرب تغيير البحث أو خيارات التصفية.' : 'ستظهر الأحداث المستلمة من بوابات الدفع هنا.'"
            />
        @else
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                <div class="min-w-0">
                    <h2 class="text-sm font-bold text-foreground">سجل الأحداث</h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">عرض {{ $this->events->count() }} من أصل {{ $this->events->total() }} حدث.</p>
                </div>
            </div>
            <div class="overflow-x-auto border-t border-border">
                <table class="w-full min-w-[60rem] border-separate border-spacing-0 text-center text-sm">
                    <thead>
                        <tr>
                            @foreach (['البوابة', 'نوع الحدث', 'الحالة', 'الدفع المرتبط', 'وقت الاستلام', 'وقت المعالجة', 'الإجراءات'] as $heading)
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-3 py-4 text-center text-[11px] font-bold text-muted-foreground">{{ $heading }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->events as $event)
                            <tr class="border-b border-border/70 transition-colors last:border-0 hover:bg-muted/40" wire:key="webhook-{{ $event->id }}">
                                <td class="px-3 py-3 align-top font-semibold text-foreground">{{ $event->gateway?->name ?? '—' }}</td>
                                <td class="px-3 py-3 align-top">
                                    <span class="block text-xs font-semibold text-foreground">{{ \App\Models\WebhookEvent::eventTypeLabel($event->event_type) }}</span>
                                    <span class="mt-0.5 block break-all text-[11px] text-muted-foreground" dir="ltr">{{ $event->event_type }}</span>
                                </td>
                                <td class="px-3 py-3 align-top"><x-ui.status-badge :status="$event->status->value" /></td>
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
                                <td class="px-3 py-3 align-top">
                                    <div class="flex flex-col items-center gap-1">
                                        <a href="{{ route('dashboard.gateways.webhooks.show', $event) }}" wire:navigate class="inline-grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-border hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring" aria-label="عرض تفاصيل الحدث {{ $event->event_id }}" title="عرض التفاصيل">
                                            <x-icon name="eye" class="h-4 w-4" />
                                        </a>
                                        @if ($event->attempts > 1)
                                            <span class="whitespace-nowrap text-[10px] text-warning">تكرار ×{{ $event->attempts }}</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($this->events->hasPages())<div>{{ $this->events->links('vendor.pagination.dashboard') }}</div>@endif
        @endif
    </x-ui.card>
</div>
