<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0A382F">

    <title>@hasSection('title')@yield('title') — @endif Payment Flow</title>
    <meta name="description" content="@yield('meta_description', 'لوحة تحكم Payment Flow.')">

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

    @include('components.theme.theme-init')

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    @stack('css')
</head>
<body
    x-data="{
        sidebarOpen: (() => {
            try {
                return JSON.parse(localStorage.getItem('pf-sidebar-open')) !== false;
            } catch (error) {
                return true;
            }
        })(),
        drawer: false,
        toggleSidebar() {
            this.sidebarOpen = !this.sidebarOpen;
            try {
                localStorage.setItem('pf-sidebar-open', JSON.stringify(this.sidebarOpen));
            } catch (error) {}
        },
        toggleSidebarForViewport() {
            if (window.matchMedia('(min-width: 64rem)').matches) {
                this.toggleSidebar();
            } else {
                this.drawer = false;
            }
        },
    }"
    @keydown.escape.window="drawer = false"
    x-on:livewire:navigated.window="drawer = false"
    class="bg-background text-foreground antialiased"
>
    <a
        href="#main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:start-4 focus:top-4 focus:z-50 focus:rounded-xl focus:bg-primary focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-primary-foreground"
    >
        تخطي إلى المحتوى
    </a>

    <div class="flex min-h-screen">

        <x-dashboard.sidebar />

        <div class="flex min-h-screen min-w-0 flex-1 flex-col">

            <x-dashboard.header />

            <main id="main-content" class="relative flex-1">
                <div class="pointer-events-none absolute inset-0 grid-pattern" aria-hidden="true"></div>

                <div class="relative mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
                    @yield('content')
                </div>
            </main>

        </div>

    </div>

    <x-ui.toast />

    @livewireScripts
    @stack('scripts')
</body>
</html>
