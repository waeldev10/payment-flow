@extends('layouts.dashboard')

@section('title', 'المنتجات')

@section('content')
    <div class="space-y-6">
        <x-ui.page-header title="المنتجات">
            <x-ui.button :flat="true" :href="route('dashboard.products.create')" size="md">
                <x-icon name="plus" class="h-4 w-4" />
                إضافة منتج
            </x-ui.button>
        </x-ui.page-header>

        <livewire:dashboard.products.index />
    </div>
@endsection
