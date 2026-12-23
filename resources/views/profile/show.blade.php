@extends('layouts.app')

@section('title', 'الملف الشخصي')

@section('content')

    @php
        $user = auth('web')->user();
        $initial = mb_substr($user->name, 0, 1);
    @endphp

    <section class="relative overflow-hidden border-b border-border/70">

        <div class="pointer-events-none absolute inset-0 grid-pattern" aria-hidden="true"></div>

        <div class="relative mx-auto w-full max-w-7xl px-4 py-10 sm:px-6 sm:py-12 lg:px-8">
            <div class="flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-4">
                    <span class="grid h-16 w-16 shrink-0 place-items-center rounded-2xl bg-sidebar text-2xl font-bold text-sidebar-accent shadow-sm" aria-hidden="true">
                        {{ $initial }}
                    </span>

                    <div class="min-w-0">
                        <h1 class="text-2xl font-bold tracking-tight text-foreground">{{ $user->name }}</h1>
                        <p class="mt-1 text-sm text-muted-foreground">تفاصيل الحساب وحالة التفعيل</p>
                    </div>
                </div>

                @if ($user->role->isAdmin())
                    <x-ui.button :href="route('admin.login')" variant="secondary" size="md">
                        <x-icon name="layout-dashboard" class="h-4 w-4" />
                        <span>فتح لوحة التحكم</span>
                    </x-ui.button>
                @endif
            </div>

            <div class="mt-7 rounded-2xl border border-border bg-surface/80 p-4 sm:p-5">
                <h2 class="text-sm font-bold text-foreground">معلومات الحساب</h2>
                <dl class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="min-w-0 border-s-2 border-primary/20 ps-3">
                        <dt class="text-xs text-muted-foreground">البريد الإلكتروني</dt>
                        <dd class="mt-1 truncate text-sm font-semibold text-foreground" dir="ltr">{{ $user->email }}</dd>
                    </div>

                    <div class="border-s-2 border-primary/20 ps-3">
                        <dt class="text-xs text-muted-foreground">الدور</dt>
                        <dd class="mt-1.5"><x-ui.status-badge :status="$user->role->value" /></dd>
                    </div>

                    <div class="border-s-2 border-primary/20 ps-3">
                        <dt class="text-xs text-muted-foreground">حالة الحساب</dt>
                        <dd class="mt-1.5"><x-ui.status-badge status="active" /></dd>
                    </div>

                    <div class="border-s-2 border-primary/20 ps-3">
                        <dt class="text-xs text-muted-foreground">تاريخ الانضمام</dt>
                        <dd class="mt-1 text-sm font-semibold text-foreground">{{ $user->created_at?->locale('ar')->translatedFormat('j F Y') }}</dd>
                    </div>
                </dl>
            </div>
        </div>
    </section>

    <section class="py-10">
        <div class="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 sm:px-6 lg:grid-cols-2 lg:px-8">
            <livewire:profile.update-profile />
            <livewire:profile.update-password />

            <div class="mt-6 lg:col-span-2">
                <a href="{{ route('home') }}" wire:navigate class="inline-flex items-center gap-1.5 rounded text-sm font-medium text-link hover:underline">
                <x-icon name="arrow-right" class="h-4 w-4" />
                العودة إلى المتجر
                </a>
            </div>
        </div>
    </section>

@endsection
