@extends('layouts.dashboard')

@section('title', 'إضافة منتج')

@section('content')
    <div class="space-y-6">
        <x-ui.page-header title="إضافة منتج">
            <x-ui.button :flat="true" :href="route('dashboard.products.index')" variant="secondary" size="md">
                <x-icon name="arrow-right" class="h-4 w-4" />
                العودة للمنتجات
            </x-ui.button>
        </x-ui.page-header>

        <livewire:dashboard.products.create />
    </div>
@endsection
