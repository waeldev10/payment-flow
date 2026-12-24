@extends('layouts.app')

@section('title', 'طلباتي')

@section('content')
    <section class="mx-auto w-full max-w-7xl space-y-5 px-4 py-7 sm:px-6 sm:py-10 lg:px-8">
        <div>
            <p class="text-xs font-medium text-muted-foreground">حسابك</p>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-foreground">طلباتي</h1>
        </div>

        <livewire:storefront.orders.index />
    </section>
@endsection
