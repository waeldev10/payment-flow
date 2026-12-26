@extends('layouts.app')

@section('title', 'تفاصيل الطلب')

@section('content')
    <section class="mx-auto w-full max-w-7xl space-y-5 px-4 py-7 sm:px-6 sm:py-10 lg:px-8">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <a href="{{ route('orders.index') }}" wire:navigate class="inline-flex items-center gap-1.5 rounded text-xs font-medium text-link hover:underline">
                    <x-icon name="arrow-right" class="h-3.5 w-3.5" />
                    طلباتي
                </a>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-foreground">تفاصيل الطلب</h1>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <x-orders.actions :order="$order" context="storefront" />
            </div>
        </div>

        @if (session('payment_error'))
            <div role="alert" class="rounded-xl border border-destructive/20 bg-destructive/5 px-4 py-3 text-sm text-destructive">{{ session('payment_error') }}</div>
        @elseif (session('payment_outcome'))
            @php
                $paymentOutcome = session('payment_outcome');
            @endphp
            <div role="{{ in_array($paymentOutcome, ['failed', 'expired'], true) ? 'alert' : 'status' }}" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3 text-sm {{ match ($paymentOutcome) { 'succeeded' => 'border-success/20 bg-success/5 text-success', 'failed' => 'border-destructive/20 bg-destructive/5 text-destructive', 'expired' => 'border-warning/20 bg-warning/5 text-warning', 'cancelled' => 'border-border bg-surface text-foreground', default => 'border-primary/20 bg-primary/5 text-foreground' } }}">
                <span>{{ __('payments.return_outcome.'.$paymentOutcome) }}</span>
                @if (in_array($paymentOutcome, ['processing', 'cancelled', 'failed', 'expired'], true))
                    <livewire:orders.payment-status-refresh
                        :order-id="$order->id"
                        layout="inline"
                        :key="'payment-status-refresh-alert-'.$order->id"
                    />
                @endif
            </div>
        @elseif (session('payment_returned'))
            <div role="status" class="rounded-xl border border-border bg-surface px-4 py-3 text-sm text-foreground">تمت إعادتك من صفحة الدفع. يجري تأكيد حالة الدفع من مزود الخدمة؛ ستظهر الحالة هنا بعد وصول التأكيد.</div>
        @elseif (session('payment_cancelled'))
            <div role="status" class="rounded-xl border border-border bg-surface px-4 py-3 text-sm text-foreground">ألغيت متابعة الدفع. يمكنك بدء الدفع من جديد ما دام الطلب قيد الانتظار.</div>
        @elseif (session('payment_pending'))
            <div role="status" class="rounded-xl border border-border bg-surface px-4 py-3 text-sm text-foreground">طلب الدفع قيد المعالجة. أعد المحاولة من هذه الصفحة بعد تحديث الحالة.</div>
        @endif

        <div class="grid min-w-0 gap-5 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)] lg:items-start">
            <div class="min-w-0 space-y-5">
                <x-ui.card :flat="true" class="min-w-0 p-5 sm:p-6">
                    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-border pb-4">
                        <div class="min-w-0">
                            <p class="text-[11px] font-medium text-muted-foreground">رقم الطلب</p>
                            <h2 class="mt-1 break-all text-lg font-bold text-foreground" dir="ltr">{{ $order->order_number }}</h2>
                            <p class="mt-1.5 inline-flex items-center gap-1.5 text-xs text-muted-foreground">
                                <x-icon name="calendar" class="h-3.5 w-3.5" />
                                <span>{{ $order->created_at?->locale('ar')->translatedFormat('j F Y، H:i') }}</span>
                            </p>
                        </div>
                        <x-ui.status-badge :status="$order->status->value" class="shrink-0" />
                    </div>

                    <div class="mt-4 flex items-center justify-between gap-3">
                        <h3 class="text-sm font-bold text-foreground">المنتجات</h3>
                        <span class="text-[11px] text-muted-foreground">{{ $order->items->count() }} منتج</span>
                    </div>
                    <div class="mt-3 space-y-3">
                        @foreach ($order->items as $item)
                            <div wire:key="order-item-{{ $item->id }}" class="flex min-w-0 items-start gap-3 rounded-xl border border-border/70 bg-background/40 p-3">
                                <span class="grid h-16 w-16 shrink-0 place-items-center overflow-hidden rounded-xl border border-border bg-muted text-muted-foreground" aria-hidden="true">
                                    @if ($item->product?->image)
                                        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($item->product->image) }}" alt="" class="h-full w-full object-cover">
                                    @else
                                        <x-icon name="package" class="h-6 w-6" />
                                    @endif
                                </span>
                                <div class="min-w-0 flex-1">
                                    <h4 class="break-words text-sm font-bold text-foreground">{{ $item->product_name }}</h4>
                                    <p class="mt-1 text-xs leading-5 text-muted-foreground">الكمية: {{ $item->quantity }} × {{ number_format($item->unit_price / 100, 2) }} {{ $order->currency }}</p>
                                </div>
                                <p class="shrink-0 text-sm font-bold tabular-nums text-foreground" dir="auto">{{ number_format($item->total_price / 100, 2) }} {{ $order->currency }}</p>
                            </div>
                        @endforeach
                    </div>
                </x-ui.card>

                @if ($order->payments->isNotEmpty())
                    <x-ui.card :flat="true" class="min-w-0 p-5 sm:p-6">
                        <div class="flex items-center justify-between gap-3">
                            <h2 class="text-sm font-bold text-foreground">ملخص الدفع</h2>
                            <span class="text-[11px] text-muted-foreground">{{ $order->payments->count() }} عملية دفع</span>
                        </div>
                        <div class="mt-3 divide-y divide-border">
                            @foreach ($order->payments as $payment)
                                <div wire:key="customer-payment-{{ $payment->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div class="min-w-0">
                                        <p class="break-all text-xs font-semibold text-foreground" dir="ltr">{{ $payment->payment_number }}</p>
                                        <p class="mt-1 text-sm font-bold tabular-nums text-foreground" dir="auto">{{ number_format($payment->amount / 100, 2) }} {{ $payment->currency }}</p>
                                    </div>
                                    <x-ui.status-badge :status="$payment->status->value" class="shrink-0" />
                                </div>
                                @if ($loop->first && $payment->attempts->isNotEmpty())
                                    @php
                                        $latestAttempt = $payment->attempts->first();
                                    @endphp
                                    <div class="pb-3 text-xs text-muted-foreground">
                                        <span>المحاولة {{ $latestAttempt->attempt_number }}: {{ $latestAttempt->status->value }}</span>
                                        @if ($latestAttempt->status->value === 'processing')
                                            <span class="ms-1">— يجري التحقق من نتيجة الدفع.</span>
                                        @endif
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </x-ui.card>
                @endif
            </div>

            <x-ui.card :flat="true" class="min-w-0 p-5 sm:p-6">
                <h2 class="text-sm font-bold text-foreground">ملخص المبلغ</h2>
                <dl class="mt-4 grid gap-3 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-muted-foreground">المجموع الفرعي</dt>
                        <dd class="font-semibold tabular-nums text-foreground" dir="auto">{{ number_format($order->subtotal / 100, 2) }} {{ $order->currency }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-muted-foreground">الخصم</dt>
                        <dd class="font-semibold tabular-nums text-foreground" dir="auto">{{ number_format($order->discount_amount / 100, 2) }} {{ $order->currency }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-primary/15 bg-primary/5 px-3 py-3">
                        <dt class="font-bold text-foreground">الإجمالي</dt>
                        <dd class="text-base font-bold tabular-nums text-primary" dir="auto">{{ number_format($order->total_amount / 100, 2) }} {{ $order->currency }}</dd>
                    </div>
                </dl>
                @if ($order->status->value === 'pending')
                    @php
                        $latestPayment = $order->payments->first();
                        $latestAttempt = $latestPayment?->attempts->first();
                        $hasActiveAttempt = $latestAttempt !== null && in_array($latestAttempt->status->value, ['pending', 'processing'], true);
                    @endphp
                    <form method="POST" action="{{ route('orders.payment', $order) }}" class="mt-5">
                        @csrf
                        <x-ui.button :flat="true" type="submit" class="w-full" variant="primary" size="lg">
                            <x-icon name="credit-card" class="h-4 w-4" />
                            <span>{{ $latestAttempt !== null ? ($hasActiveAttempt ? __('payments.return_resume') : __('payments.return_retry')) : 'ادفع الآن' }}</span>
                        </x-ui.button>
                        <p class="mt-2 text-center text-[11px] leading-5 text-muted-foreground">ستكمل الدفع بأمان عبر صفحة Stripe المستضافة.</p>
                    </form>
                    @if ($latestAttempt !== null)
                        <div class="mt-3">
                            <livewire:orders.payment-status-refresh
                                :order-id="$order->id"
                                layout="full"
                                :key="'payment-status-refresh-card-'.$order->id"
                            />
                        </div>
                    @endif
                @elseif ($order->status->value === 'paid')
                    <p class="mt-4 rounded-xl border border-success/20 bg-success/5 px-3 py-3 text-sm font-semibold text-success">تم دفع هذا الطلب.</p>
                @endif
            </x-ui.card>
        </div>
    </section>
@endsection
