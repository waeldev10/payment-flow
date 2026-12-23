@extends('layouts.app')

@section('title', 'الإشعارات')

@section('content')

    <section class="relative overflow-hidden border-b border-border/70">
        <div class="pointer-events-none absolute inset-0 grid-pattern" aria-hidden="true"></div>

        <div class="relative mx-auto w-full max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
            <div class="flex items-center gap-3">
                <span class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-primary/10 text-primary" aria-hidden="true">
                    <x-icon name="bell" class="h-6 w-6" />
                </span>
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-foreground">مركز الإشعارات</h1>
                    <p class="mt-0.5 text-xs text-muted-foreground">تابع آخر التحديثات والأنشطة المتعلقة بحسابك وطلباتك.</p>
                </div>
            </div>
        </div>
    </section>

    <div class="mx-auto w-full max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <livewire:notifications.index guard="web" />

        <div class="mt-6">
            <a href="{{ route('home') }}" wire:navigate class="inline-flex items-center gap-1.5 rounded text-sm font-medium text-link hover:underline">
                <x-icon name="arrow-right" class="h-4 w-4" />
                العودة إلى المتجر
            </a>
        </div>
    </div>

@endsection
