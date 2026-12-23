@extends('layouts.auth-dash')

@section('title', 'دخول لوحة التحكم')

@section('content')

    <div class="text-center">

        <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-primary/10 text-primary" aria-hidden="true">
            <x-icon name="shield-check" class="h-6 w-6" />
        </span>

        <h1 class="mt-3 text-2xl font-bold tracking-tight text-foreground">دخول لوحة التحكم</h1>
        <p class="mt-1.5 text-sm leading-6 text-muted-foreground">هذه المساحة مخصصة لمشرفي Payment Flow</p>

    </div>

    <livewire:dashboard.auth.login />

    <div class="mt-5 border-t border-border pt-4 text-center">

        <a href="{{ route('home') }}" wire:navigate class="inline-flex items-center gap-1.5 rounded text-sm font-medium text-link hover:underline">
            <x-icon name="arrow-right" class="h-4 w-4" />
            العودة إلى المتجر
        </a>

    </div>

@endsection
