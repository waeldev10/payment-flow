@extends('layouts.dashboard')

@section('title', 'تفاصيل الدفع')

@section('content')
    <div class="space-y-6">
        <x-ui.page-header title="تفاصيل الدفع">
            <x-ui.button :flat="true" :href="route('dashboard.payments.index')" variant="secondary" size="md">
                <x-icon name="arrow-right" class="h-4 w-4" /> العودة للمدفوعات
            </x-ui.button>
        </x-ui.page-header>

        <div class="grid min-w-0 gap-5 xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] xl:items-start">
            <x-ui.card :flat="true" class="min-w-0 p-5 sm:p-6">
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-border pb-4">
                    <div class="min-w-0">
                        <p class="text-[11px] font-medium text-muted-foreground">رقم الدفع</p>
                        <h2 class="mt-1 break-all text-lg font-bold text-foreground" dir="ltr">{{ $payment->payment_number }}</h2>
                        <p class="mt-1.5 text-xs text-muted-foreground">أُنشئ في {{ $payment->created_at?->locale('ar')->translatedFormat('j F Y، H:i') }}</p>
                    </div>
                    <x-ui.status-badge :status="$payment->status->value" class="shrink-0" />
                </div>

                <dl class="mt-4 grid gap-3 sm:grid-cols-2">
                    <div class="min-w-0 rounded-xl border border-border bg-background/40 p-3">
                        <dt class="text-[11px] text-muted-foreground">المبلغ</dt>
                        <dd class="mt-1 text-base font-bold tabular-nums text-foreground" dir="auto">{{ number_format($payment->amount / 100, 2) }} {{ $payment->currency }}</dd>
                    </div>
                    <div class="min-w-0 rounded-xl border border-border bg-background/40 p-3">
                        <dt class="text-[11px] text-muted-foreground">الطلب</dt>
                        <dd class="mt-1 text-sm font-semibold text-foreground">
                            @if ($payment->order)
                                <a href="{{ route('dashboard.orders.show', $payment->order) }}" wire:navigate class="text-link hover:underline" dir="ltr">{{ $payment->order->order_number }}</a>
                            @else
                                <span class="text-muted-foreground">غير متاح</span>
                            @endif
                        </dd>
                    </div>
                    <div class="min-w-0 rounded-xl border border-border bg-background/40 p-3">
                        <dt class="text-[11px] text-muted-foreground">العميل</dt>
                        <dd class="mt-1 truncate text-sm font-semibold text-foreground">{{ $payment->order?->user?->name ?? 'مستخدم محذوف' }}</dd>
                        <dd class="mt-0.5 break-all text-xs text-muted-foreground" dir="ltr">{{ $payment->order?->customer_email ?? '—' }}</dd>
                    </div>
                    <div class="min-w-0 rounded-xl border border-border bg-background/40 p-3">
                        <dt class="text-[11px] text-muted-foreground">وقت التأكيد</dt>
                        <dd class="mt-1 text-sm font-semibold text-foreground">{{ $payment->paid_at?->locale('ar')->translatedFormat('j F Y، H:i') ?? '—' }}</dd>
                        @if ($payment->order)
                            <dd class="mt-1 text-[11px] text-muted-foreground">حالة الطلب: {{ $payment->order->status->value }}</dd>
                        @endif
                    </div>
                </dl>
            </x-ui.card>

            <div class="min-w-0 space-y-5">
                <x-ui.card :flat="true" class="min-w-0 p-5 sm:p-6">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="text-sm font-bold text-foreground">الاستردادات</h2>
                        <span class="text-[11px] text-muted-foreground">{{ $payment->refunds->count() }} عملية</span>
                    </div>
                    @forelse ($payment->refunds as $refund)
                        <div wire:key="payment-detail-refund-{{ $refund->id }}" class="mt-3 rounded-xl border border-border bg-background/40 p-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-sm font-bold tabular-nums text-foreground" dir="auto">{{ number_format($refund->amount / 100, 2) }} {{ $refund->currency }}</span>
                                <x-ui.status-badge :status="$refund->status->value" />
                            </div>
                            <p class="mt-2 break-all text-xs text-muted-foreground" dir="ltr">{{ $refund->gateway_refund_id ?? '—' }}</p>
                            <p class="mt-1 text-[11px] text-muted-foreground">أُنشئ في {{ $refund->created_at?->locale('ar')->translatedFormat('j F Y، H:i') }}</p>
                        </div>
                    @empty
                        <p class="mt-3 text-xs text-muted-foreground">لا توجد استردادات مسجلة لهذه العملية.</p>
                    @endforelse
                </x-ui.card>

                <x-ui.card :flat="true" class="min-w-0 p-5 sm:p-6">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="text-sm font-bold text-foreground">الإشعارات المرتبطة</h2>
                        <span class="text-[11px] text-muted-foreground">{{ $notifications->count() }} إشعار</span>
                    </div>
                    <p class="mt-2 text-[11px] leading-5 text-muted-foreground">تُعرض الإشعارات المسجلة في قاعدة البيانات فقط. قد يكون البريد أو الإشعار المؤجل قيد الانتظار ولم يُسجل بعد.</p>
                    <div class="mt-3 space-y-2">
                        @forelse ($notifications as $notification)
                            <div wire:key="payment-detail-notification-{{ $notification->id }}" class="rounded-xl border border-border bg-background/40 p-3">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <p class="text-xs font-bold text-foreground">{{ $notification->data['title'] ?? 'إشعار دفع' }}</p>
                                    <span class="text-[10px] text-muted-foreground">{{ $notification->created_at?->locale('ar')->translatedFormat('j F Y، H:i') }}</span>
                                </div>
                                <p class="mt-1 text-xs leading-5 text-muted-foreground">{{ $notification->data['message'] ?? '—' }}</p>
                                <p class="mt-1 text-[10px] text-muted-foreground">{{ $notification->read_at ? 'مقروء' : 'غير مقروء' }}</p>
                            </div>
                        @empty
                            <p class="text-xs text-muted-foreground">لا توجد إشعارات مسجلة لهذا الدفع بعد.</p>
                        @endforelse
                    </div>
                </x-ui.card>
            </div>
        </div>

        <x-ui.card :flat="true" class="min-w-0 overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                <div>
                    <h2 class="text-sm font-bold text-foreground">محاولات الدفع</h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">لا تُعرض بيانات الطلب الخام أو استجابة المزود.</p>
                </div>
                <span class="text-[11px] text-muted-foreground">{{ $payment->attempts->count() }} محاولة</span>
            </div>
            @if ($payment->attempts->isEmpty())
                <x-ui.empty-state class="m-4" icon="credit-card" title="لا توجد محاولات دفع" description="لم تُسجل أي محاولة لهذه العملية بعد." />
            @else
                <div class="overflow-x-auto border-t border-border">
                    <table class="w-full min-w-[56rem] border-separate border-spacing-0 text-center text-sm">
                        <thead>
                            <tr>
                                @foreach (['#', 'البوابة', 'مرجع البوابة', 'الحالة', 'الخطأ', 'البدء', 'الاكتمال'] as $heading)
                                    <th scope="col" class="whitespace-nowrap border-y-2 border-border px-3 py-3 text-[11px] font-bold text-muted-foreground">{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($payment->attempts as $attempt)
                                <tr wire:key="payment-detail-attempt-{{ $attempt->id }}" class="border-b border-border/70 last:border-0">
                                    <td class="px-3 py-3 align-top font-bold text-foreground">{{ $attempt->attempt_number }}</td>
                                    <td class="px-3 py-3 align-top text-xs text-foreground">{{ $attempt->gateway?->name ?? '—' }}</td>
                                    <td class="break-all px-3 py-3 align-top text-xs text-foreground" dir="ltr">{{ $attempt->gateway_reference ?? '—' }}</td>
                                    <td class="px-3 py-3 align-top"><x-ui.status-badge :status="$attempt->status->value" /></td>
                                    <td class="min-w-[12rem] whitespace-normal break-words px-3 py-3 align-top text-xs text-muted-foreground">
                                        @if ($attempt->error_code || $attempt->error_message)
                                            <span class="block" dir="ltr">{{ $attempt->error_code ?? '—' }}</span>
                                            <span class="mt-0.5 block">{{ $attempt->error_message }}</span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 align-top text-xs text-muted-foreground">{{ $attempt->initiated_at?->locale('ar')->translatedFormat('j F Y، H:i') ?? '—' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 align-top text-xs text-muted-foreground">{{ $attempt->completed_at?->locale('ar')->translatedFormat('j F Y، H:i') ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.card>

        <x-ui.card :flat="true" class="min-w-0 overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                <div>
                    <h2 class="text-sm font-bold text-foreground">أحداث الويب هوك المرتبطة</h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">روابط لسجل الأحداث الكامل دون كشف الحمولة الخام.</p>
                </div>
                <span class="text-[11px] text-muted-foreground">{{ $webhookEvents->count() }} حدث</span>
            </div>
            @if ($webhookEvents->isEmpty())
                <x-ui.empty-state class="m-4" icon="activity" title="لا توجد أحداث ويب هوك" description="لم يصل أي حدث ويب هوك مرتبط بهذه المحاولات بعد." />
            @else
                <div class="overflow-x-auto border-t border-border">
                    <table class="w-full min-w-[48rem] border-separate border-spacing-0 text-center text-sm">
                        <thead>
                            <tr>
                                @foreach (['نوع الحدث', 'البوابة', 'الحالة', 'وقت الاستلام', 'المعالجة', 'الإجراءات'] as $heading)
                                    <th scope="col" class="whitespace-nowrap border-y-2 border-border px-3 py-3 text-[11px] font-bold text-muted-foreground">{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($webhookEvents as $event)
                                <tr wire:key="payment-detail-webhook-{{ $event->id }}" class="border-b border-border/70 last:border-0">
                                    <td class="px-3 py-3 align-top">
                                        <span class="block text-xs font-semibold text-foreground">{{ \App\Models\WebhookEvent::eventTypeLabel($event->event_type) }}</span>
                                        <span class="mt-0.5 block break-all text-[11px] text-muted-foreground" dir="ltr">{{ $event->event_type }}</span>
                                    </td>
                                    <td class="px-3 py-3 align-top text-xs text-foreground">{{ $event->gateway?->name ?? '—' }}</td>
                                    <td class="px-3 py-3 align-top"><x-ui.status-badge :status="$event->status->value" /></td>
                                    <td class="whitespace-nowrap px-3 py-3 align-top text-xs text-muted-foreground">{{ $event->created_at?->locale('ar')->translatedFormat('j F Y، H:i') }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 align-top text-xs text-muted-foreground">{{ $event->processed_at?->locale('ar')->translatedFormat('j F Y، H:i') ?? '—' }}</td>
                                    <td class="px-3 py-3 align-top">
                                        <a href="{{ route('dashboard.gateways.webhooks.show', $event) }}" wire:navigate class="inline-grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-border hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring" aria-label="عرض تفاصيل الحدث {{ $event->event_id }}" title="عرض تفاصيل الحدث">
                                            <x-icon name="eye" class="h-4 w-4" />
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.card>
    </div>
@endsection
