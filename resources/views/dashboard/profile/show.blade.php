@extends('layouts.dashboard')

@section('title', 'ملفي الشخصي')

@section('content')

    <div class="space-y-6">

        <x-ui.page-header title="ملفي الشخصي" />

        <div class="grid gap-6 lg:grid-cols-3">
            <x-ui.card :flat="true" class="p-6 lg:col-span-1">
                <div class="flex flex-col items-center text-center">
                    <span class="grid h-20 w-20 place-items-center rounded-full bg-primary/10 text-2xl font-bold text-primary" aria-hidden="true">
                        {{ mb_substr($user->name, 0, 1) }}
                    </span>
                    <h2 class="mt-4 text-lg font-bold text-foreground">{{ $user->name }}</h2>
                    <p class="mt-0.5 text-xs text-muted-foreground" dir="ltr">{{ $user->email }}</p>

                    <div class="mt-3 flex flex-wrap items-center justify-center gap-2">
                        <x-ui.status-badge :status="$user->role->value" />
                        <x-ui.status-badge status="active" />
                    </div>
                </div>

                <dl class="mt-6 grid gap-3 border-t border-border pt-5">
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
                </dl>
            </x-ui.card>

            <div class="space-y-6 lg:col-span-2">
                <livewire:dashboard.profile.update-profile />
                <livewire:dashboard.profile.update-password />
            </div>
        </div>
    </div>

@endsection
