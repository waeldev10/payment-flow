@extends('layouts.app')

@section('title', $product->name)

@section('content')
    <section class="mx-auto w-full max-w-7xl px-4 py-7 sm:px-6 sm:py-12 lg:px-8">
        <a href="{{ route('products.index') }}" class="inline-flex items-center gap-1.5 rounded text-sm font-medium text-link hover:underline" wire:navigate>
            <x-icon name="arrow-right" class="h-4 w-4" />
            العودة للمنتجات
        </a>

        <div class="mt-5 grid min-w-0 gap-5 sm:gap-8 lg:grid-cols-2 lg:items-start">
            <div class="overflow-hidden rounded-2xl border border-border bg-surface">
                @if ($product->image)
                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($product->image) }}" alt="{{ $product->name }}" class="aspect-square w-full object-cover">
                @else
                    <div class="grid aspect-square place-items-center bg-muted text-muted-foreground" aria-hidden="true"><x-icon name="package" class="h-16 w-16" /></div>
                @endif
            </div>

            <div class="min-w-0 space-y-5 rounded-2xl border border-border bg-surface p-5 sm:p-7">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <span class="inline-flex items-center gap-2 text-xs font-medium text-muted-foreground">
                        <span class="h-2 w-2 rounded-full bg-success" aria-hidden="true"></span>
                        حالة التوفر
                    </span>
                    <x-ui.status-badge :status="$product->is_active ? 'active' : 'inactive'" :label="$product->is_active ? 'متاح' : 'غير متاح'" />
                </div>
                <div>
                    <h1 class="text-2xl font-bold leading-tight tracking-tight text-foreground sm:text-3xl">{{ $product->name }}</h1>
                    <p class="mt-3 text-2xl font-bold tabular-nums text-primary" dir="auto">{{ $product->formattedPrice() }}</p>
                    <p class="mt-1 text-xs text-muted-foreground">العملة: {{ $product->currency }}</p>
                </div>
                <div class="border-t border-border pt-5">
                    <h2 class="text-sm font-bold text-foreground">وصف المنتج</h2>
                    <p class="mt-2 whitespace-pre-line text-sm leading-7 text-muted-foreground">{{ $product->description ?: 'لا يوجد وصف إضافي لهذا المنتج.' }}</p>
                </div>
                <dl class="grid gap-3 border-t border-border pt-5 sm:grid-cols-2">
                    <div class="min-w-0 rounded-xl border border-border bg-background/50 p-3">
                        <dt class="text-[11px] font-medium text-muted-foreground">الرابط المختصر</dt>
                        <dd class="mt-1.5 break-all text-xs font-semibold text-foreground" dir="ltr">{{ $product->slug }}</dd>
                    </div>
                    <div class="rounded-xl border border-border bg-background/50 p-3">
                        <dt class="text-[11px] font-medium text-muted-foreground">تاريخ الإضافة</dt>
                        <dd class="mt-1.5 text-xs font-semibold text-foreground">{{ $product->created_at?->locale('ar')->translatedFormat('j F Y') ?? '—' }}</dd>
                    </div>
                </dl>
                <livewire:storefront.orders.create :product="$product" />
            </div>
        </div>
    </section>
@endsection
