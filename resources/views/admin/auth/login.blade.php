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

    <form @submit.prevent class="mt-6 space-y-4">

        <div>
            <x-ui.label for="admin_email">البريد الإلكتروني</x-ui.label>
            <x-ui.input
                id="admin_email"
                name="email"
                type="email"
                autocomplete="email"
                placeholder="admin@paymentflow.test"
                dir="ltr"
                class="mt-1.5"
            />
        </div>

        <div>
            <div class="flex items-center justify-between gap-3">
                <x-ui.label for="admin_password">كلمة المرور</x-ui.label>
                <a href="#" @click.prevent class="rounded text-xs font-medium text-link hover:underline">نسيت كلمة المرور؟</a>
            </div>
            <div x-data="{ showPassword: false }" dir="ltr" class="relative mt-1.5">
                <x-ui.input
                    id="admin_password"
                    name="password"
                    type="password"
                    x-bind:type="showPassword ? 'text' : 'password'"
                    autocomplete="current-password"
                    placeholder="••••••••"
                    dir="ltr"
                    class="pe-11 text-start"
                />
                <button
                    type="button"
                    x-on:click="showPassword = !showPassword"
                    class="absolute inset-y-1.5 end-1.5 grid w-9 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    :aria-label="showPassword ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور'"
                    :aria-pressed="showPassword ? 'true' : 'false'"
                    :title="showPassword ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور'"
                >
                    <span x-show="!showPassword"><x-icon name="eye" class="h-[18px] w-[18px]" /></span>
                    <span x-show="showPassword" x-cloak><x-icon name="eye-off" class="h-[18px] w-[18px]" /></span>
                </button>
            </div>
        </div>

        <label class="flex items-center gap-2.5 text-sm text-foreground">
            <input type="checkbox" name="remember" class="ui-checkbox h-4 w-4 rounded border border-input bg-surface" />
            <span>تذكرني على هذا الجهاز</span>
        </label>

        <x-ui.button :flat="true" type="submit" class="w-full">
            <x-icon name="log-out" class="h-4 w-4 rotate-180" />
            <span>الدخول إلى لوحة التحكم</span>
        </x-ui.button>

    </form>

    <div class="mt-5 border-t border-border pt-4 text-center">
        
        <a href="{{ route('home') }}" class="inline-flex items-center gap-1.5 rounded text-sm font-medium text-link hover:underline">
            <x-icon name="arrow-right" class="h-4 w-4" />
            العودة إلى المتجر
        </a>

    </div>

@endsection
