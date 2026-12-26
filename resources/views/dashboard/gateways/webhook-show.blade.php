@extends('layouts.dashboard')

@section('title', 'تفاصيل حدث الويب هوك')

@section('content')
    @php
        $safePayloadLabels = [
            'payment_reference' => 'مرجع الدفع لدى المزود',
            'refund_reference' => 'مرجع الاسترداد لدى المزود',
            'payment_status' => 'حالة الدفع في الحدث',
            'refund_status' => 'حالة الاسترداد في الحدث',
            'amount_minor' => 'المبلغ بالوحدات الصغرى',
            'currency' => 'العملة',
            'payment_intent_reference' => 'مرجع نية الدفع',
            'metadata' => 'بيانات وصفية آمنة',
        ];
        $attempt = $event->paymentAttempt;
        $refund = $event->refund;
        $relatedPayment = $attempt?->payment ?? $refund?->payment;
        $relatedOrder = $relatedPayment?->order;
    @endphp

    <div class="space-y-6">
        <x-ui.page-header title="تفاصيل حدث الويب هوك">
            <x-ui.button :flat="true" :href="route('dashboard.gateways.webhooks')" variant="secondary" size="md">
                <x-icon name="arrow-right" class="h-4 w-4" /> العودة للأحداث
            </x-ui.button>
        </x-ui.page-header>

        <x-ui.card :flat="true" class="min-w-0 overflow-hidden">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-border p-5 sm:p-6">
                <div class="min-w-0">
                    <p class="text-[11px] font-medium text-muted-foreground">نوع الحدث</p>
                    <h2 class="mt-1 text-lg font-bold text-foreground">{{ \App\Models\WebhookEvent::eventTypeLabel($event->event_type) }}</h2>
                    <p class="mt-1 break-all text-xs font-medium text-muted-foreground" dir="ltr">{{ $event->event_type }}</p>
                    @if (str_starts_with($event->event_type, 'payment_intent.'))
                        <p class="mt-2 text-xs leading-5 text-muted-foreground">هذا الحدث معلوماتي فقط ولا يغيّر حالة الدفع أو الطلب.</p>
                    @endif
                    <p class="mt-2 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                        <span>{{ $event->gateway?->name ?? 'بوابة غير متاحة' }}</span>
                        @if ($event->gateway?->code)
                            <span class="rounded-md bg-muted px-2 py-0.5 font-medium" dir="ltr">{{ $event->gateway->code }}</span>
                        @endif
                    </p>
                    <p class="mt-3 text-[11px] font-medium text-muted-foreground">معرّف الحدث</p>
                    <p class="mt-0.5 break-all text-xs font-semibold text-foreground" dir="ltr">{{ $event->event_id }}</p>
                </div>
                <x-ui.status-badge :status="$event->status->value" class="shrink-0" />
            </div>

            <dl class="grid gap-3 p-5 sm:grid-cols-2 sm:p-6 lg:grid-cols-4">
                <div class="min-w-0 rounded-xl border border-border bg-background/40 p-3">
                    <dt class="text-[11px] text-muted-foreground">البوابة / المزود</dt>
                    <dd class="mt-1 text-sm font-semibold text-foreground">{{ $event->gateway?->name ?? 'غير متاح' }}</dd>
                    @if ($event->gateway?->code)
                        <dd class="mt-0.5 text-xs text-muted-foreground" dir="ltr">{{ $event->gateway->code }}</dd>
                    @endif
                </div>
                <div class="min-w-0 rounded-xl border border-border bg-background/40 p-3">
                    <dt class="text-[11px] text-muted-foreground">محاولات المعالجة</dt>
                    <dd class="mt-1 text-sm font-semibold text-foreground">{{ $event->attempts }}</dd>
                </div>
                <div class="min-w-0 rounded-xl border border-border bg-background/40 p-3">
                    <dt class="text-[11px] text-muted-foreground">وقت الاستلام</dt>
                    <dd class="mt-1 text-sm text-foreground">{{ $event->created_at?->locale('ar')->translatedFormat('j F Y، H:i') ?? '—' }}</dd>
                </div>
                <div class="min-w-0 rounded-xl border border-border bg-background/40 p-3">
                    <dt class="text-[11px] text-muted-foreground">وقت المعالجة</dt>
                    <dd class="mt-1 text-sm text-foreground">{{ $event->processed_at?->locale('ar')->translatedFormat('j F Y، H:i') ?? '—' }}</dd>
                </div>
            </dl>
        </x-ui.card>

        <div class="grid min-w-0 gap-5 lg:grid-cols-2">
            <x-ui.card :flat="true" class="min-w-0 p-5 sm:p-6">
                <h2 class="text-sm font-bold text-foreground">الدفع ومحاولة الدفع</h2>

                <div class="mt-4 space-y-3">
                    <div class="min-w-0 rounded-xl border border-border bg-background/40 p-3">
                        <p class="text-[11px] font-medium text-muted-foreground">الدفع المرتبط</p>
                        @if ($relatedPayment)
                            <div class="mt-1.5 flex flex-wrap items-center justify-between gap-2">
                                <a href="{{ route('dashboard.payments.show', $relatedPayment) }}" wire:navigate class="break-all text-sm font-bold text-link hover:underline" dir="ltr">{{ $relatedPayment->payment_number }}</a>
                                <x-ui.status-badge :status="$relatedPayment->status->value" />
                            </div>
                            <p class="mt-1 text-xs font-semibold tabular-nums text-foreground" dir="auto">{{ number_format($relatedPayment->amount / 100, 2) }} {{ $relatedPayment->currency }}</p>
                            @if ($relatedOrder)
                                <p class="mt-1 text-[11px] text-muted-foreground">
                                    الطلب المرتبط:
                                    <a href="{{ route('dashboard.orders.show', $relatedOrder) }}" wire:navigate class="font-semibold text-link hover:underline" dir="ltr">{{ $relatedOrder->order_number }}</a>
                                </p>
                            @endif
                        @else
                            <p class="mt-1 text-xs text-muted-foreground">غير مرتبط بعملية دفع.</p>
                        @endif
                    </div>

                    <div class="min-w-0 rounded-xl border border-border bg-background/40 p-3">
                        <p class="text-[11px] font-medium text-muted-foreground">محاولة الدفع المرتبطة</p>
                        @if ($attempt)
                            <div class="mt-1.5 flex flex-wrap items-center justify-between gap-2">
                                <span class="text-sm font-bold text-foreground">المحاولة #{{ $attempt->attempt_number }}</span>
                                <x-ui.status-badge :status="$attempt->status->value" />
                            </div>
                            <p class="mt-1 text-xs text-muted-foreground">مرجع البوابة: <span class="break-all font-medium text-foreground" dir="ltr">{{ $attempt->gateway_reference ?? '—' }}</span></p>
                        @else
                            <p class="mt-1 text-xs text-muted-foreground">غير مرتبطة بمحاولة دفع.</p>
                        @endif
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card :flat="true" class="min-w-0 p-5 sm:p-6">
                <h2 class="text-sm font-bold text-foreground">الاسترداد المرتبط</h2>

                @if ($refund)
                    <dl class="mt-4 grid gap-3 sm:grid-cols-2">
                        <div class="min-w-0 rounded-xl border border-border bg-background/40 p-3">
                            <dt class="text-[11px] text-muted-foreground">مبلغ الاسترداد</dt>
                            <dd class="mt-1 text-sm font-bold tabular-nums text-foreground" dir="auto">{{ number_format($refund->amount / 100, 2) }} {{ $refund->currency }}</dd>
                        </div>
                        <div class="min-w-0 rounded-xl border border-border bg-background/40 p-3">
                            <dt class="text-[11px] text-muted-foreground">الحالة</dt>
                            <dd class="mt-1.5"><x-ui.status-badge :status="$refund->status->value" /></dd>
                        </div>
                        <div class="min-w-0 rounded-xl border border-border bg-background/40 p-3 sm:col-span-2">
                            <dt class="text-[11px] text-muted-foreground">مرجع الاسترداد لدى المزود</dt>
                            <dd class="mt-1 break-all text-xs font-semibold text-foreground" dir="ltr">{{ $refund->gateway_refund_id ?? '—' }}</dd>
                        </div>
                        <div class="min-w-0 rounded-xl border border-border bg-background/40 p-3">
                            <dt class="text-[11px] text-muted-foreground">تاريخ الإنشاء</dt>
                            <dd class="mt-1 text-xs text-foreground">{{ $refund->created_at?->locale('ar')->translatedFormat('j F Y، H:i') ?? '—' }}</dd>
                        </div>
                        <div class="min-w-0 rounded-xl border border-border bg-background/40 p-3">
                            <dt class="text-[11px] text-muted-foreground">تاريخ المعالجة</dt>
                            <dd class="mt-1 text-xs text-foreground">{{ $refund->processed_at?->locale('ar')->translatedFormat('j F Y، H:i') ?? '—' }}</dd>
                        </div>
                    </dl>
                @else
                    <p class="mt-4 rounded-xl border border-border bg-background/40 p-3 text-xs text-muted-foreground">لا يوجد استرداد مرتبط بهذا الحدث.</p>
                @endif
            </x-ui.card>
        </div>

        @if ($event->last_error)
            <div role="alert" class="rounded-2xl border border-destructive/20 bg-destructive/10 p-4 sm:p-5">
                <h2 class="text-sm font-bold text-destructive">خطأ المعالجة</h2>
                <p class="mt-1 whitespace-pre-wrap break-words text-sm text-foreground">{{ $event->last_error }}</p>
            </div>
        @endif

        <x-ui.card :flat="true" class="min-w-0 p-5 sm:p-6">
            <div>
                <h2 class="text-sm font-bold text-foreground">بيانات الحدث الآمنة</h2>
                <p class="mt-0.5 text-xs leading-5 text-muted-foreground">تُعرض فقط الحقول المسموح بها بعد استبعاد الحمولة الخام وبيانات المزود الحساسة.</p>
            </div>

            @if ($safePayload === [])
                <p class="mt-4 rounded-xl border border-border bg-background/40 p-3 text-xs text-muted-foreground">لا توجد بيانات آمنة مسجلة لهذا الحدث.</p>
            @else
                <dl class="mt-4 grid gap-3 sm:grid-cols-2">
                    @foreach ($safePayload as $key => $value)
                        <div class="min-w-0 rounded-xl border border-border bg-background/40 p-3">
                            <dt class="text-[11px] font-medium text-muted-foreground">{{ $safePayloadLabels[$key] ?? $key }}</dt>
                            @if (is_array($value))
                                <dd class="mt-1 min-w-0">
                                    <pre class="max-h-64 overflow-auto whitespace-pre-wrap break-all rounded-lg border border-border bg-muted/40 p-2 text-[11px] text-foreground" dir="ltr">{{ json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                </dd>
                            @elseif (is_scalar($value) && (string) $value !== '')
                                <dd class="mt-1 break-all text-xs font-semibold text-foreground" dir="auto">{{ $value }}</dd>
                            @else
                                <dd class="mt-1 text-xs text-muted-foreground">—</dd>
                            @endif
                        </div>
                    @endforeach
                </dl>
            @endif
        </x-ui.card>
    </div>
@endsection
