@extends('layouts.app')

@section('title', 'إنشاء حساب')

@section('content')

    <section class="relative overflow-hidden">
        <div class="pointer-events-none absolute inset-0 grid-pattern" aria-hidden="true"></div>

        <div class="relative mx-auto flex max-w-7xl items-center justify-center px-4 py-12 sm:px-6 sm:py-16 lg:px-8">
            <div class="w-full max-w-md">
                <div class="rounded-3xl border border-border bg-surface p-6 sm:p-7">
                    <livewire:auth.register />
                </div>
            </div>
        </div>
    </section>

@endsection
