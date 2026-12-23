<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0A382F">

    <title>@hasSection('title')@yield('title') — @endif Payment Flow</title>
    <meta name="description" content="@yield('meta_description', 'دخول لوحة تحكم Payment Flow.')">

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

    @include('components.theme.theme-init')

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    @stack('css')
</head>
<body class="min-h-screen bg-background text-foreground antialiased">
    <div class="relative flex min-h-screen flex-col overflow-hidden">
        <div class="pointer-events-none absolute inset-0 grid-pattern" aria-hidden="true"></div>

        <header class="relative z-10 mx-auto flex w-full max-w-6xl items-center justify-between gap-3 px-4 py-4 sm:px-6 sm:py-5">
            <x-brand.logo :flat="true" />
            <x-theme.theme-toggle variant="icon" />
        </header>

        <main class="relative z-10 flex flex-1 items-center justify-center px-4 py-6 sm:py-8">
            <div class="w-full max-w-md">
                <div class="rounded-3xl border border-border bg-surface p-6 sm:p-7">
                    @yield('content')
                </div>
            </div>
        </main>
    </div>

    <x-ui.toast />

    @livewireScripts
    @stack('scripts')
</body>
</html>
