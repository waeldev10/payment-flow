@extends('layouts.app')

@section('title', 'الرئيسية')
@section('meta_description', 'Payment Flow — واجهة متجر عربية بسيطة لعرض المنتجات وإنشاء الطلبات ومتابعة المدفوعات عبر عدة بوابات.')

@section('content')

    <section class="border-b border-border/70 bg-gradient-to-br from-primary/5 via-surface/40 to-accent/5">

        <div class="mx-auto grid w-full max-w-7xl gap-8 px-4 py-10 sm:px-6 sm:py-14 lg:grid-cols-2 lg:items-center lg:gap-16 lg:px-8 lg:py-20">
            <div>
                <span class="inline-flex items-center gap-2 rounded-full bg-primary/10 px-3 py-1 text-xs font-semibold text-primary">
                    <x-icon name="sparkles" class="h-3.5 w-3.5 text-primary" />
                    واجهة متجر عربية
                </span>

                <h1 class="mt-4 max-w-2xl text-3xl font-bold leading-[1.35] tracking-tight text-foreground sm:text-4xl lg:text-5xl">
                    مدفوعات واضحة،
                    <span class="relative inline-block">
                        <span class="relative z-10">ورحلة شراء أسهل.</span>
                        <span class="absolute inset-x-0 bottom-1.5 z-0 h-3 rounded-full bg-accent/20" aria-hidden="true"></span>
                    </span>
                </h1>

                <p class="mt-4 max-w-xl text-sm leading-7 text-muted-foreground sm:text-base sm:leading-8">
                    Payment Flow واجهة متجر عربية بسيطة تجمع عرض المنتجات وإنشاء الطلبات ومتابعة المدفوعات عبر عدة بوابات في مكان واحد.
                </p>

                <div class="mt-6 flex flex-wrap items-center gap-2">
                    <x-ui.button :href="route('home') . '#products'" size="md">
                        تصفح المنتجات
                        <x-icon name="arrow-left" class="h-4 w-4" />
                    </x-ui.button>
                    @guest('web')
                        <x-ui.button :href="route('register')" variant="secondary" size="md">
                            إنشاء حساب
                            <x-icon name="user-plus" class="h-4 w-4" />
                        </x-ui.button>
                    @endguest
                </div>

                <ul class="mt-6 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs font-medium text-muted-foreground">
                    <li class="flex items-center gap-1.5"><x-icon name="check" class="h-4 w-4 text-success" /> واجهة عربية RTL</li>
                    <li class="flex items-center gap-1.5"><x-icon name="check" class="h-4 w-4 text-success" /> وضع ليلي ونهاري</li>
                    <li class="flex items-center gap-1.5"><x-icon name="check" class="h-4 w-4 text-success" /> مسار طلب ودفع منفصل</li>
                </ul>
            </div>

            <div class="relative mx-auto w-full max-w-md lg:max-w-none">
                <div class="rounded-2xl border border-border bg-surface p-4 sm:p-5">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <p class="text-sm font-bold text-foreground">مسار الطلب والدفع</p>
                            <p class="mt-0.5 text-[11px] text-muted-foreground">نظرة مبسطة على رحلة العملية.</p>
                        </div>
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary" aria-hidden="true">
                            <x-icon name="credit-card" class="h-5 w-5" />
                        </span>
                    </div>

                    <ol class="mt-6 space-y-3">
                        @php
                            $flow = [
                                ['label' => 'اختر المنتج', 'icon' => 'store'],
                                ['label' => 'راجع الطلب', 'icon' => 'shopping-bag'],
                                ['label' => 'أكمل الدفع', 'icon' => 'shield-check'],
                            ];
                        @endphp
                        @foreach ($flow as $index => $stage)
                            <li class="flex items-center gap-3 rounded-xl border border-border bg-background/50 px-3.5 py-3">
                                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary" aria-hidden="true">
                                    <x-icon :name="$stage['icon']" class="h-4 w-4" />
                                </span>
                                <span class="flex-1 text-sm font-semibold text-foreground">{{ $stage['label'] }}</span>
                                <span class="font-mono text-[11px] font-semibold text-muted-foreground/70" dir="ltr">0{{ $index + 1 }}</span>
                            </li>
                        @endforeach
                    </ol>

                    <div class="mt-5 flex items-start gap-2 rounded-xl bg-muted/60 px-3.5 py-2.5 text-[11px] leading-5 text-muted-foreground">
                        <x-icon name="shield-check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-accent" />
                        <span>فصل حالة الطلب عن حالة الدفع يوضح كل مرحلة بوضوح.</span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="products" class="mx-auto w-full max-w-7xl scroll-mt-20 px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
        <div class="mb-6 flex flex-col gap-4 sm:mb-8 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <div class="flex items-center gap-2">
                    <span class="grid h-9 w-9 place-items-center rounded-xl bg-primary/10 text-primary" aria-hidden="true"><x-icon name="package" class="h-4 w-4" /></span>
                    <h2 class="text-2xl font-bold tracking-tight text-foreground">المنتجات المتاحة</h2>
                </div>
            </div>
            <x-ui.button :flat="true" :href="route('products.index')" variant="secondary" size="md" class="self-start sm:self-auto">
                عرض جميع المنتجات
                <x-icon name="arrow-left" class="h-4 w-4" />
            </x-ui.button>
        </div>

        <div class="grid auto-rows-fr gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @forelse ($products as $product)
            <x-storefront.product-card wire:key="home-product-{{ $product->id }}" :product="$product" />
        @empty
            <div class="sm:col-span-2 lg:col-span-4">
                <x-ui.empty-state
                    icon="package"
                    title="لا توجد منتجات متاحة حاليا"
                    description="سيتم عرض المنتجات الفعالة هنا عند توفرها."
                />
            </div>
        @endforelse
        </div>
    </section>

    <section id="how" class="mx-auto w-full max-w-7xl scroll-mt-20 border-t border-border/70 px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
        <div class="mx-auto max-w-2xl text-center">
            <h2 class="text-2xl font-bold tracking-tight text-foreground">كيف يعمل المتجر</h2>
            <p class="mx-auto mt-4 max-w-md text-sm leading-7 text-muted-foreground">
                اختر المنتج الذي ترغب به من قائمة المنتجات، ثم سجل دخولك إلى حسابك لإنشاء الطلب وإتمام الدفع عبر البوابات المتاحة.
            </p>
        </div>

        <div class="relative mt-10 grid gap-5 sm:grid-cols-3 sm:gap-6">
            <div class="pointer-events-none absolute inset-x-[16.6667%] top-6 hidden h-px bg-gradient-to-l from-transparent via-primary/25 to-transparent sm:block" aria-hidden="true"></div>
            @php
                $steps = [
                    ['icon' => 'store', 'title' => 'اختر المنتج', 'description' => 'تصفح المنتجات الفعالة وتفاصيلها داخل واجهة المتجر.'],
                    ['icon' => 'shopping-bag', 'title' => 'أنشئ الطلب', 'description' => 'راجع ملخص الطلب وتأكد من المنتجات قبل المتابعة إلى الدفع.'],
                    ['icon' => 'shield-check', 'title' => 'أكمل الدفع', 'description' => 'اختر بوابة الدفع المناسبة وتابع حالة العملية خطوة بخطوة.'],
                ];
            @endphp
            @foreach ($steps as $step)
                <div class="relative flex min-w-0 items-start gap-4 rounded-2xl bg-transparent py-2 sm:flex-col sm:items-center sm:gap-5 sm:py-0 sm:text-center">
                    <div class="relative z-10 flex shrink-0 flex-col items-center gap-3">
                        <span class="grid h-12 w-12 place-items-center rounded-2xl border border-primary/20 bg-background text-sm font-bold text-primary shadow-sm shadow-foreground/5" aria-hidden="true">
                            <x-icon :name="$step['icon']" class="h-5 w-5" />
                        </span>
                        <span class="font-mono text-[11px] font-semibold text-muted-foreground" dir="ltr">0{{ $loop->iteration }}</span>
                    </div>
                    <div class="min-w-0 pt-1 sm:pt-0">
                        <h3 class="text-base font-bold text-foreground">{{ $step['title'] }}</h3>
                        <p class="mt-2 max-w-sm text-sm leading-7 text-muted-foreground">{{ $step['description'] }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

@endsection
