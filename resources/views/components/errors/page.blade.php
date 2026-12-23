@props(['code', 'title', 'description'])

@php
    $dashboardContext = request()->is('dashboard*', 'admin*');
    $destination = $dashboardContext ? route('dashboard.index') : route('home');
    $destinationLabel = $dashboardContext ? 'العودة إلى لوحة التحكم' : 'العودة إلى المتجر';
@endphp

<main class="mx-auto flex min-h-[55vh] max-w-3xl items-center justify-center px-4 py-12 sm:px-6">
    <section class="w-full rounded-3xl border border-border bg-surface p-7 text-center sm:p-10" aria-labelledby="error-title">
        <p class="mx-auto inline-flex rounded-xl border border-border px-3 py-1.5 text-xs font-bold tracking-wide text-muted-foreground" aria-label="رمز الخطأ">{{ $code }}</p>
        <h1 id="error-title" class="mt-4 text-2xl font-bold tracking-tight text-foreground sm:text-3xl">{{ $title }}</h1>
        <p class="mx-auto mt-2 max-w-xl text-sm leading-7 text-muted-foreground">{{ $description }}</p>
        <x-ui.button :href="$destination" size="md" class="mt-6">
            <x-icon name="arrow-right" class="h-4 w-4" />
            {{ $destinationLabel }}
        </x-ui.button>
    </section>
</main>
