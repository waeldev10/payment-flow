@extends('layouts.auth-dash')

@section('title', 'غير مصرح')

@section('content')

    @php
        $rawMessage = isset($exception) ? trim((string) $exception->getMessage()) : '';
        $allowedMessages = [
            __('auth.admin_only'),
            __('auth.customer_only'),
        ];

        $message = in_array($rawMessage, $allowedMessages, true)
            ? $rawMessage
            : 'ليس لديك صلاحية الوصول إلى هذه الصفحة.';
    @endphp

    <div class="text-center">
        <span class="mx-auto inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-destructive/10 text-destructive" aria-hidden="true">
            <x-icon name="shield" class="h-6 w-6" />
        </span>

        <h1 class="mt-3 text-2xl font-bold tracking-tight text-foreground">غير مصرح</h1>
        <p class="mt-1.5 text-sm leading-6 text-muted-foreground">
            {{ $message }}
        </p>

        <a href="{{ route('home') }}" class="mt-5 inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90">
            <x-icon name="arrow-right" class="h-4 w-4" />
            العودة إلى المتجر
        </a>
    </div>

@endsection
