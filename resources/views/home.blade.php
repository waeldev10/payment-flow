@extends('layouts.app')

@section('title', 'الرئيسية')
@section('meta_description', 'Payment Flow — واجهة متجر عربية بسيطة لعرض المنتجات وإنشاء الطلبات ومتابعة المدفوعات عبر عدة بوابات.')

@section('content')

    <section class="border-b border-border/70 bg-surface/40">

        <div class="mx-auto grid max-w-7xl gap-8 px-4 py-10 sm:px-6 sm:py-14 lg:grid-cols-2 lg:items-center lg:gap-16 lg:px-8 lg:py-20">
            <div>
                <span class="inline-flex items-center gap-2 rounded-full bg-primary/10 px-3 py-1 text-xs font-semibold text-primary">
                    <x-icon name="sparkles" class="h-3.5 w-3.5 text-primary" />
                    واجهة متجر عربية
                </span>

                <h1 class="mt-4 text-3xl font-bold leading-[1.4] tracking-tight text-foreground sm:text-4xl lg:text-5xl">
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
                    @auth('web')
                        <x-ui.button :href="route('profile.show')" variant="secondary" size="md">
                            حسابي
                            <x-icon name="user" class="h-4 w-4" />
                        </x-ui.button>
                    @else
                        <x-ui.button :href="route('register')" variant="secondary" size="md">
                            إنشاء حساب
                            <x-icon name="user-plus" class="h-4 w-4" />
                        </x-ui.button>

                        <x-ui.button :href="route('login')" variant="ghost" size="md">
                            تسجيل الدخول
                        </x-ui.button>
                    @endauth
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

    <section id="products" class="mx-auto max-w-7xl scroll-mt-20 px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
        <div class="mb-6 flex items-center justify-between gap-4">
            <div>
                <h2 class="text-2xl font-bold tracking-tight text-foreground">المنتجات المتاحة</h2>
                <p class="mt-1 text-sm text-muted-foreground">تصفح المنتجات الفعالة المتاحة للشراء.</p>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @forelse ($products as $product)
            <article class="flex h-full flex-col rounded-2xl border border-border bg-surface p-5 transition-colors hover:border-primary/35">
                <div class="flex flex-1 flex-col gap-3">
                    <div class="flex items-start justify-between gap-2">
                        <h3 class="min-w-0 truncate text-base font-semibold text-foreground">{{ $product->name }}</h3>
                        <span class="shrink-0 text-sm font-semibold text-primary">{{ $product->formattedPrice() }}</span>
                    </div>

                    @if ($product->description)
                        <p class="line-clamp-2 text-sm text-muted-foreground">{{ $product->description }}</p>
                    @endif

                    <div class="mt-auto flex items-center justify-between gap-2 border-t border-border/50 pt-4">
                        <span class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-primary/10 px-2 py-1 text-[11px] font-semibold text-primary">
                            <x-icon name="package" class="h-3 w-3" />
                            متاح للطلب
                        </span>

                        @auth('web')
                            <a href="{{ route('profile.show') }}" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-primary transition-colors hover:bg-primary/5">
                                حسابي
                            </a>
                        @else
                            <a href="{{ route('login') }}" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground">
                                تسجيل الدخول للشراء
                            </a>
                        @endauth
                    </div>
                </div>
            </article>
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

    <section id="how" class="mx-auto max-w-7xl scroll-mt-20 border-t border-border/70 px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
        <div class="mx-auto max-w-2xl text-center">
            <h2 class="text-2xl font-bold tracking-tight text-foreground">كيف يعمل المتجر</h2>
            <p class="mt-4 text-sm leading-7 text-muted-foreground max-w-md mx-auto">
                اختر المنتج الذي ترغب به من قائمة المنتجات، ثم سجل دخولك إلى حسابك لإنشاء الطلب وإتمام الدفع عبر البوابات المتاحة.
            </p>
        </div>

        <div class="mt-12 grid gap-8 sm:grid-cols-3">
            @php
                $steps = [
                    ['icon' => 'store', 'title' => 'اختر المنتج', 'description' => 'تصفح المنتجات الفعالة وتفاصيلها داخل واجهة المتجر.'],
                    ['icon' => 'shopping-bag', 'title' => 'أنشئ الطلب', 'description' => 'راجع ملخص الطلب وتأكد من المنتجات قبل المتابعة إلى الدفع.'],
                    ['icon' => 'shield-check', 'title' => 'أكمل الدفع', 'description' => 'اختر بوابة الدفع المناسبة وتابع حالة العملية خطوة بخطوة.'],
                ];
            @endphp
            @foreach ($steps as $step)
                <div class="flex flex-col items-center gap-3 rounded-2xl border border-border bg-surface p-6 text-center">
                    <span class="grid h-12 w-12 place-items-center rounded-xl bg-primary/10 text-primary" aria-hidden="true">
                        <x-icon :name="$step['icon']" class="h-5 w-5" />
                    </span>
                    <h3 class="text-lg font-bold text-foreground">{{ $step['title'] }}</h3>
                    <p class="text-sm text-muted-foreground leading-6">{{ $step['description'] }}</p>
                </div>
            @endforeach
        </div>
    </section>

@endsection
