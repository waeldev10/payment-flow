@extends('layouts.dashboard')

@section('title', 'تعديل بوابة الدفع')

@section('content')
    <div class="space-y-6">
        <x-ui.page-header title="تعديل بوابة الدفع">
            <x-ui.button :flat="true" :href="route('dashboard.gateways.index')" variant="secondary" size="md">بوابات الدفع</x-ui.button>
        </x-ui.page-header>

        <livewire:dashboard.gateways.edit :gateway="$gateway" />
    </div>
@endsection
