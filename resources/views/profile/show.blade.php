@extends('layouts.app')

@section('title', 'الملف الشخصي')

@section('content')

    @php
        $user = auth('web')->user();
        $initial = mb_substr($user->name, 0, 1);
    @endphp

    <section class="relative overflow-hidden border-b border-border/70">

        <div class="pointer-events-none absolute inset-0 grid-pattern" aria-hidden="true"></div>

        <div class="relative mx-auto max-w-5xl px-4 py-10 sm:px-6 sm:py-12 lg:px-8">
            <div class="flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-4">
                    <span class="grid h-16 w-16 shrink-0 place-items-center rounded-2xl bg-primary text-2xl font-bold text-primary-foreground shadow-sm" aria-hidden="true">
                        {{ $initial }}
                    </span>

                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="text-2xl font-bold tracking-tight text-foreground">{{ $user->name }}</h1>
                            <x-ui.status-badge :status="$user->role->value" />
                        </div>
                        <p class="mt-1 truncate text-sm text-muted-foreground" dir="ltr">{{ $user->email }}</p>
                    </div>
                </div>

                @if ($user->role->isAdmin())
                    <x-ui.button :href="route('admin.login')" variant="secondary" size="md">
                        <x-icon name="layout-dashboard" class="h-4 w-4" />
                        <span>فتح لوحة التحكم</span>
                    </x-ui.button>
                @endif
            </div>

            <div class="mt-6 grid grid-cols-1 gap-3 border-t border-border pt-6 sm:grid-cols-2 lg:grid-cols-4">
                <div class="flex items-center gap-3 rounded-xl border border-border/70 bg-muted/30 p-3">
                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary" aria-hidden="true">
                        <x-icon name="mail" class="h-4 w-4" />
                    </span>
                    <div class="min-w-0">
                        <dt class="text-[11px] text-muted-foreground">البريد الإلكتروني</dt>
                        <dd class="mt-0.5 truncate text-xs font-semibold text-foreground" dir="ltr">{{ $user->email }}</dd>
                    </div>
                </div>

                <div class="flex items-center gap-3 rounded-xl border border-border/70 bg-muted/30 p-3">
                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary" aria-hidden="true">
                        <x-icon name="shield-check" class="h-4 w-4" />
                    </span>
                    <div class="min-w-0">
                        <dt class="text-[11px] text-muted-foreground">الدور</dt>
                        <dd class="mt-0.5 text-xs font-semibold text-foreground">{{ $user->role === \App\Enums\UserRole::Admin ? 'مدير' : 'عميل' }}</dd>
                    </div>
                </div>

                <div class="flex items-center gap-3 rounded-xl border border-border/70 bg-muted/30 p-3">
                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-success/10 text-success" aria-hidden="true">
                        <x-icon name="check-circle" class="h-4 w-4" />
                    </span>
                    <div class="min-w-0">
                        <dt class="text-[11px] text-muted-foreground">الحالة</dt>
                        <dd class="mt-0.5 text-xs font-semibold text-foreground">مفعل</dd>
                    </div>
                </div>

                <div class="flex items-center gap-3 rounded-xl border border-border/70 bg-muted/30 p-3">
                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-muted text-muted-foreground" aria-hidden="true">
                        <x-icon name="calendar-days" class="h-4 w-4" />
                    </span>
                    <div class="min-w-0">
                        <dt class="text-[11px] text-muted-foreground">تاريخ الانضمام</dt>
                        <dd class="mt-0.5 text-xs font-semibold text-foreground">{{ $user->created_at?->locale('ar')->translatedFormat('j F Y') }}</dd>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-5xl px-4 py-10 sm:px-6 lg:px-8">
        <div class="grid gap-6 lg:grid-cols-2">
            <livewire:profile.update-profile />
            <livewire:profile.update-password />
        </div>

        <div class="mt-6">
            <a href="{{ route('home') }}" class="inline-flex items-center gap-1.5 rounded text-sm font-medium text-link hover:underline">
                <x-icon name="arrow-right" class="h-4 w-4" />
                العودة إلى المتجر
            </a>
        </div>
    </section>

@endsection
