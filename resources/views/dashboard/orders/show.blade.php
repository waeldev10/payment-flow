@extends('layouts.dashboard')

@section('title', 'تفاصيل الطلب')

@section('content')
    <div class="space-y-6">
        <x-ui.page-header title="تفاصيل الطلب">
            <div class="flex flex-wrap items-center gap-2">
                <x-orders.actions :order="$order" context="dashboard" />
                <x-ui.button :flat="true" :href="route('dashboard.orders.index')" variant="secondary" size="md">
                    <x-icon name="arrow-right" class="h-4 w-4" /> العودة للطلبات
                </x-ui.button>
            </div>
        </x-ui.page-header>

        <div class="grid min-w-0 gap-5 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)] xl:items-start">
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

                <h3 class="mt-4 text-sm font-bold text-foreground">العميل</h3>
                <dl class="mt-3 grid gap-3 sm:grid-cols-2">
                    <div class="min-w-0 rounded-xl border border-border bg-background/40 p-3">
                        <dt class="text-[11px] text-muted-foreground">الاسم</dt>
                        <dd class="mt-1 truncate text-sm font-semibold text-foreground">{{ $order->user?->name ?? 'مستخدم محذوف' }}</dd>
                    </div>
                    <div class="min-w-0 rounded-xl border border-border bg-background/40 p-3">
                        <dt class="text-[11px] text-muted-foreground">البريد الإلكتروني وقت الطلب</dt>
                        <dd class="mt-1 break-all text-sm font-semibold text-foreground" dir="ltr">{{ $order->customer_email }}</dd>
                    </div>
                </dl>

                <div class="mt-5 flex items-center justify-between gap-3 border-t border-border pt-4">
                    <h3 class="text-sm font-bold text-foreground">المنتجات</h3>
                    <span class="text-[11px] text-muted-foreground">{{ $order->items->count() }} منتج</span>
                </div>
                <div class="mt-3 space-y-3">
                    @foreach ($order->items as $item)
                        <div wire:key="dashboard-order-item-{{ $item->id }}" class="flex min-w-0 items-start gap-3 rounded-xl border border-border/70 bg-background/40 p-3">
                            <span class="grid h-16 w-16 shrink-0 place-items-center overflow-hidden rounded-xl border border-border bg-muted text-muted-foreground" aria-hidden="true">
                                @if ($item->product?->image)
                                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($item->product->image) }}" alt="" class="h-full w-full object-cover">
                                @else
                                    <x-icon name="package" class="h-6 w-6" />
                                @endif
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="break-words text-sm font-semibold text-foreground">{{ $item->product_name }}</p>
                                <p class="mt-1 text-xs leading-5 text-muted-foreground">{{ $item->quantity }} × {{ number_format($item->unit_price / 100, 2) }} {{ $order->currency }}</p>
                            </div>
                            <p class="shrink-0 text-sm font-bold tabular-nums text-foreground" dir="auto">{{ number_format($item->total_price / 100, 2) }} {{ $order->currency }}</p>
                        </div>
                    @endforeach
                </div>

                <dl class="mt-4 grid max-w-sm gap-2.5 border-t border-border pt-4 text-sm sm:ms-auto">
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">المجموع الفرعي</dt>
                        <dd class="font-semibold tabular-nums text-foreground" dir="auto">{{ number_format($order->subtotal / 100, 2) }} {{ $order->currency }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">الخصم</dt>
                        <dd class="font-semibold tabular-nums text-foreground" dir="auto">{{ number_format($order->discount_amount / 100, 2) }} {{ $order->currency }}</dd>
                    </div>
                    <div class="flex justify-between gap-3 rounded-xl border border-primary/15 bg-primary/5 px-3 py-2.5">
                        <dt class="font-bold text-foreground">الإجمالي</dt>
                        <dd class="font-bold tabular-nums text-primary" dir="auto">{{ number_format($order->total_amount / 100, 2) }} {{ $order->currency }}</dd>
                    </div>
                </dl>
            </x-ui.card>

            <x-ui.card :flat="true" class="min-w-0 p-5 sm:p-6">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-sm font-bold text-foreground">المدفوعات</h2>
                    @if ($order->payments->isNotEmpty())
                        <span class="text-[11px] text-muted-foreground">{{ $order->payments->count() }} عملية دفع</span>
                    @endif
                </div>
                @forelse ($order->payments as $payment)
                    <div wire:key="dashboard-payment-{{ $payment->id }}" class="mt-4 rounded-xl border border-border bg-background/40 p-4">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="break-all text-xs font-semibold text-foreground" dir="ltr">{{ $payment->payment_number }}</p>
                                <p class="mt-1 text-sm font-bold tabular-nums text-foreground" dir="auto">{{ number_format($payment->amount / 100, 2) }} {{ $payment->currency }}</p>
                            </div>
                            <x-ui.status-badge :status="$payment->status->value" class="shrink-0" />
                        </div>
                        @if ($payment->attempts->isNotEmpty())
                            <div class="mt-3 border-t border-border pt-3">
                                <p class="text-[11px] font-semibold text-muted-foreground">محاولات الدفع</p>
                                <div class="mt-2 flex flex-wrap gap-2">
                                    @foreach ($payment->attempts as $attempt)
                                        <span wire:key="payment-attempt-{{ $attempt->id }}" class="inline-flex items-center gap-2 rounded-lg border border-border bg-surface px-2.5 py-1.5 text-[11px] text-foreground">
                                            محاولة {{ $attempt->attempt_number }}
                                            <x-ui.status-badge :status="$attempt->status->value" />
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                        @if ($payment->refunds->isNotEmpty())
                            <div class="mt-3 border-t border-border pt-3">
                                <p class="text-[11px] font-semibold text-muted-foreground">ملخص الاسترداد</p>
                                <div class="mt-2 space-y-2">
                                    @foreach ($payment->refunds as $refund)
                                        <div wire:key="payment-refund-{{ $refund->id }}" class="flex items-center justify-between gap-2 text-xs">
                                            <span class="font-semibold text-foreground" dir="auto">{{ number_format($refund->amount / 100, 2) }} {{ $refund->currency }}</span>
                                            <x-ui.status-badge :status="$refund->status->value" />
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                @empty
                    <x-ui.empty-state class="mt-4" icon="credit-card" title="لا توجد مدفوعات" description="لم يتم إنشاء دفعة لهذا الطلب بعد." />
                @endforelse
            </x-ui.card>
        </div>
    </div>
@endsection
