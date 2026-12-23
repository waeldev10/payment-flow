@extends('layouts.dashboard')

@section('title', 'تفاصيل المنتج')

@section('content')
    <div class="space-y-6">
        <x-ui.page-header title="تفاصيل المنتج">
            <div class="flex flex-wrap gap-2">
                <x-ui.button :flat="true" :href="route('dashboard.products.index')" variant="secondary" size="md">
                    <x-icon name="arrow-right" class="h-4 w-4" /> العودة للمنتجات
                </x-ui.button>
                @if (! $product->trashed())
                    <x-ui.button :flat="true" :href="route('dashboard.products.edit', $product)" size="md">
                        <x-icon name="pencil" class="h-4 w-4" /> تعديل المنتج
                    </x-ui.button>
                @endif
            </div>
        </x-ui.page-header>

        <div class="grid min-w-0 gap-5 lg:grid-cols-2">
            <x-ui.card :flat="true" class="overflow-hidden p-3 sm:p-4">
                @if ($product->image)
                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($product->image) }}" alt="{{ $product->name }}" class="max-h-[32rem] aspect-[4/3] w-full rounded-xl bg-muted object-contain">
                @else
                    <div class="grid max-h-[32rem] aspect-[4/3] w-full place-items-center rounded-xl bg-muted text-muted-foreground" aria-hidden="true">
                        <x-icon name="package" class="h-14 w-14" />
                    </div>
                @endif
            </x-ui.card>

            <x-ui.card :flat="true" class="min-w-0 p-5 sm:p-6">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-semibold text-muted-foreground">بيانات المنتج</p>
                        <h2 class="mt-1 break-words text-xl font-bold leading-8 text-foreground sm:text-2xl">{{ $product->name }}</h2>
                    </div>
                    <x-ui.status-badge :status="$product->trashed() ? 'inactive' : ($product->is_active ? 'active' : 'inactive')" :label="$product->trashed() ? 'محذوف' : null" />
                </div>

                <div class="mt-5 border-y border-border py-4">
                    <p class="text-xs font-medium text-muted-foreground">السعر</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums text-primary" dir="auto">{{ $product->formattedPrice() }}</p>
                    <p class="mt-1 text-[11px] font-semibold text-muted-foreground">العملة: {{ $product->currency }}</p>
                </div>

                <dl class="mt-4 grid gap-3 sm:grid-cols-2">
                    <div class="min-w-0 rounded-xl border border-border bg-background/50 p-3.5">
                        <dt class="text-[11px] font-medium text-muted-foreground">الرابط المختصر</dt>
                        <dd class="mt-1.5 break-all text-xs font-semibold text-foreground" dir="ltr">{{ $product->slug }}</dd>
                    </div>
                    <div class="rounded-xl border border-border bg-background/50 p-3.5">
                        <dt class="text-[11px] font-medium text-muted-foreground">الحالة</dt>
                        <dd class="mt-1.5 text-xs font-semibold text-foreground">{{ $product->trashed() ? 'محذوف' : ($product->is_active ? 'نشط' : 'غير نشط') }}</dd>
                    </div>
                    <div class="rounded-xl border border-border bg-background/50 p-3.5">
                        <dt class="text-[11px] font-medium text-muted-foreground">أُضيف بواسطة</dt>
                        <dd class="mt-1.5 break-words text-xs font-semibold text-foreground">{{ $product->creator?->name ?? '—' }}</dd>
                    </div>
                    <div class="rounded-xl border border-border bg-background/50 p-3.5">
                        <dt class="text-[11px] font-medium text-muted-foreground">تاريخ الإضافة</dt>
                        <dd class="mt-1.5 text-xs font-semibold text-foreground">{{ $product->created_at?->locale('ar')->translatedFormat('j F Y') ?? '—' }}</dd>
                    </div>
                    @if ($product->trashed())
                        <div>
                            <dt class="text-[11px] font-medium text-muted-foreground">تاريخ الحذف</dt>
                            <dd class="mt-1 text-xs font-semibold text-foreground">{{ $product->deleted_at?->locale('ar')->translatedFormat('j F Y') ?? '—' }}</dd>
                        </div>
                    @endif
                </dl>

                <div class="mt-5 border-t border-border pt-4">
                    <h3 class="text-sm font-bold text-foreground">وصف المنتج</h3>
                    <p class="mt-2 whitespace-pre-line text-sm leading-7 text-muted-foreground">{{ $product->description ?: 'لا يوجد وصف لهذا المنتج.' }}</p>
                </div>
            </x-ui.card>
        </div>
    </div>
@endsection
