@extends('layouts.dashboard')

@section('title', 'بوابات الدفع')

@section('content')
    <div class="space-y-6">
        <x-ui.page-header title="بوابات الدفع">
            <x-ui.button :flat="true" :href="route('dashboard.gateways.webhooks')" variant="secondary" size="md">
                <x-icon name="activity" class="h-4 w-4" />
                أحداث الويب هوك
            </x-ui.button>
        </x-ui.page-header>

        <livewire:dashboard.gateways.index />
    </div>
@endsection
