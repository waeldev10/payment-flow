@extends('layouts.dashboard')

@section('title', 'تعديل المنتج')

@section('content')
    <div class="space-y-6">
        <x-ui.page-header title="تعديل المنتج">
            <x-ui.button :flat="true" :href="route('dashboard.products.show', $product)" variant="secondary" size="md">
                <x-icon name="arrow-right" class="h-4 w-4" />
                العودة لتفاصيل المنتج
            </x-ui.button>
        </x-ui.page-header>

        <livewire:dashboard.products.edit :product="$product" />
    </div>
@endsection
