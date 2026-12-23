<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0A382F">

    <title>@hasSection('title')@yield('title') — @endif Payment Flow</title>
    <meta name="description" content="@yield('meta_description', 'Payment Flow — واجهة متجر عربية لعرض المنتجات وإنشاء الطلبات ومتابعة المدفوعات.')">

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

    @include('components.theme.theme-init')

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    @stack('css')
</head>
<body
    x-data="{ mobileMenu: false, accountMenu: false }"
    @keydown.escape.window="mobileMenu = false; accountMenu = false"
    x-on:livewire:navigated.window="mobileMenu = false; accountMenu = false"
    class="flex min-h-screen flex-col bg-background text-foreground antialiased"
>
    <a
        href="#main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:start-4 focus:top-4 focus:z-50 focus:rounded-xl focus:bg-primary focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-primary-foreground"
    >
        تخطي إلى المحتوى
    </a>

    <header class="sticky top-0 z-40 border-b border-border bg-background/85 backdrop-blur-md">
        <div class="mx-auto flex h-16 max-w-7xl items-center gap-4 px-4 sm:px-6 lg:gap-8 lg:px-8">
            <x-brand.logo class="shrink-0" />

            <nav class="hidden items-center gap-1 lg:flex" aria-label="التنقل الرئيسي">
                <a
                    href="{{ route('home') }}"
                    @if (request()->routeIs('home')) aria-current="page" @endif
                    @class([
                        'rounded-lg px-3 py-2 text-sm font-semibold transition-colors',
                        'bg-primary/10 text-primary' => request()->routeIs('home'),
                        'text-muted-foreground hover:bg-muted hover:text-foreground' => ! request()->routeIs('home'),
                    ])
                >
                    الرئيسية
                </a>
                <a href="{{ route('home') }}#products" class="rounded-lg px-3 py-2 text-sm font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground">
                    المنتجات
                </a>
                <a href="{{ route('home') }}#how" class="rounded-lg px-3 py-2 text-sm font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground">
                    كيف يعمل
                </a>
            </nav>

            <div class="ms-auto flex items-center gap-2">
                <x-theme.theme-toggle variant="icon" class="hidden sm:block" />

                @auth('web')
                    <livewire:notifications.bell variant="compact" guard="web" />
                @endauth

                <div class="hidden items-center gap-2 sm:flex">
                    @guest('web')
                        <x-ui.button :href="route('login')" variant="secondary" size="sm">
                            تسجيل الدخول
                        </x-ui.button>
                        <x-ui.button :href="route('register')" variant="primary" size="sm">
                            إنشاء حساب
                        </x-ui.button>
                    @else
                        <div class="relative" @click.outside="accountMenu = false">
                            <button
                                type="button"
                                @click="accountMenu = !accountMenu"
                                class="inline-flex h-9 items-center gap-2 rounded-lg border border-border bg-surface px-3 text-sm font-semibold text-foreground transition-colors hover:bg-muted"
                                aria-haspopup="menu"
                                :aria-expanded="accountMenu ? 'true' : 'false'"
                            >
                                <span class="grid h-6 w-6 place-items-center rounded-md bg-primary/10 text-xs font-bold text-primary" aria-hidden="true">
                                    {{ mb_substr(auth('web')->user()->name, 0, 1) }}
                                </span>
                                <span class="max-w-28 truncate">{{ auth('web')->user()->name }}</span>
                                <x-icon name="chevron-down" class="h-3.5 w-3.5 text-muted-foreground" />
                            </button>

                            <div
                                x-show="accountMenu"
                                x-cloak
                                x-transition:enter="transition ease-out duration-150"
                                x-transition:enter-start="opacity-0 -translate-y-1"
                                x-transition:enter-end="opacity-100 translate-y-0"
                                x-transition:leave="transition ease-in duration-100"
                                x-transition:leave-start="opacity-100 translate-y-0"
                                x-transition:leave-end="opacity-0 -translate-y-1"
                                role="menu"
                                class="dropdown-surface absolute end-0 top-full z-50 mt-2 w-56 rounded-xl bg-surface p-1.5"
                            >
                                <div class="border-b border-border px-3 py-2">
                                    <p class="truncate text-xs font-bold text-foreground">{{ auth('web')->user()->name }}</p>
                                    <p class="truncate text-[11px] text-muted-foreground" dir="ltr">{{ auth('web')->user()->email }}</p>
                                </div>

                                <div class="mt-1 space-y-0.5">
                                    <a
                                        href="{{ route('profile.show') }}"
                                        @click="accountMenu = false"
                                        role="menuitem"
                                        class="flex items-center gap-2 rounded-lg px-3 py-2 text-xs font-medium text-foreground transition-colors hover:bg-muted"
                                    >
                                        <x-icon name="user" class="h-4 w-4 text-muted-foreground" />
                                        <span>الملف الشخصي</span>
                                    </a>

                                    <a
                                        href="{{ route('notifications.index') }}"
                                        @click="accountMenu = false"
                                        role="menuitem"
                                        class="flex items-center gap-2 rounded-lg px-3 py-2 text-xs font-medium text-foreground transition-colors hover:bg-muted"
                                    >
                                        <x-icon name="bell" class="h-4 w-4 text-muted-foreground" />
                                        <span>الإشعارات</span>
                                    </a>

                                    @if (auth('web')->user()->role->isAdmin())
                                        <a
                                            href="{{ route('admin.login') }}"
                                            @click="accountMenu = false"
                                            role="menuitem"
                                            class="flex items-center gap-2 rounded-lg px-3 py-2 text-xs font-medium text-primary transition-colors hover:bg-primary/5"
                                        >
                                            <x-icon name="layout-dashboard" class="h-4 w-4" />
                                            <span>لوحة التحكم</span>
                                        </a>
                                    @endif

                                    <form method="POST" action="{{ route('logout') }}" role="none">
                                        @csrf
                                        <button
                                            type="submit"
                                            role="menuitem"
                                            @click="accountMenu = false"
                                            class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-start text-xs font-medium text-destructive transition-colors hover:bg-destructive/10"
                                        >
                                            <x-icon name="log-out" class="h-4 w-4" />
                                            <span>تسجيل الخروج</span>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endguest
                </div>

                <button
                    type="button"
                    @click="mobileMenu = !mobileMenu"
                    class="grid h-9 w-9 place-items-center rounded-lg border border-border bg-surface text-muted-foreground transition-colors hover:bg-muted hover:text-foreground lg:hidden"
                    :aria-label="mobileMenu ? 'إغلاق قائمة التنقل' : 'فتح قائمة التنقل'"
                    aria-controls="mobile-navigation"
                    :aria-expanded="mobileMenu ? 'true' : 'false'"
                >
                    <x-icon name="menu" class="h-5 w-5" x-show="!mobileMenu" />
                    <x-icon name="x" class="h-5 w-5" x-show="mobileMenu" x-cloak />
                </button>
            </div>
        </div>

        <div
            x-show="mobileMenu"
            x-cloak
            x-transition:enter="transition ease-out duration-150"
            x-transition:enter-start="opacity-0 -translate-y-1"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-100"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 -translate-y-1"
            id="mobile-navigation"
            class="absolute inset-x-0 top-full z-40 border-b border-border bg-surface/95 shadow-sm shadow-black/5 backdrop-blur-md dark:shadow-black/40 lg:hidden"
        >
            <nav class="mx-auto flex max-w-7xl flex-col gap-1 px-4 py-4 sm:px-6" aria-label="التنقل الرئيسي للجوال">
                <a href="{{ route('home') }}" @click="mobileMenu = false" @if (request()->routeIs('home')) aria-current="page" @endif @class([
                    'rounded-lg px-3.5 py-2.5 text-sm font-semibold transition-colors',
                    'bg-primary/10 text-primary' => request()->routeIs('home'),
                    'text-foreground hover:bg-muted' => ! request()->routeIs('home'),
                ])>الرئيسية</a>
                <a href="{{ route('home') }}#products" @click="mobileMenu = false" class="rounded-lg px-3.5 py-2.5 text-sm font-semibold text-foreground transition-colors hover:bg-muted">المنتجات</a>
                <a href="{{ route('home') }}#how" @click="mobileMenu = false" class="rounded-lg px-3.5 py-2.5 text-sm font-semibold text-foreground transition-colors hover:bg-muted">كيف يعمل</a>

                <div class="mt-3 space-y-3 border-t border-border pt-4">
                    <x-theme.theme-toggle variant="segmented" class="w-fit" />

                    @guest('web')
                        <div class="grid grid-cols-2 gap-2">
                            <x-ui.button :href="route('login')" variant="secondary" size="sm" class="w-full" @click="mobileMenu = false">
                                تسجيل الدخول
                            </x-ui.button>
                            <x-ui.button :href="route('register')" size="sm" class="w-full" @click="mobileMenu = false">
                                إنشاء حساب
                            </x-ui.button>
                        </div>
                    @else
                        <a href="{{ route('profile.show') }}" @click="mobileMenu = false" class="flex items-center gap-2 rounded-lg px-3.5 py-2.5 text-sm font-medium text-foreground transition-colors hover:bg-muted">
                            <x-icon name="user" class="h-4 w-4 text-muted-foreground" />
                            <span>الملف الشخصي</span>
                        </a>

                        <a href="{{ route('notifications.index') }}" @click="mobileMenu = false" class="flex items-center gap-2 rounded-lg px-3.5 py-2.5 text-sm font-medium text-foreground transition-colors hover:bg-muted">
                            <x-icon name="bell" class="h-4 w-4 text-muted-foreground" />
                            <span>الإشعارات</span>
                        </a>

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" @click="mobileMenu = false" class="flex w-full items-center gap-2 rounded-lg px-3.5 py-2.5 text-start text-sm font-medium text-destructive transition-colors hover:bg-destructive/10">
                                <x-icon name="log-out" class="h-4 w-4" />
                                <span>تسجيل الخروج</span>
                            </button>
                        </form>
                    @endguest
                </div>
            </nav>
        </div>
    </header>

    <main id="main-content" class="flex-1">
        @yield('content')
    </main>

    <x-layout.footer />

    <x-ui.toast />

    @livewireScripts
    @stack('scripts')
</body>
</html>
