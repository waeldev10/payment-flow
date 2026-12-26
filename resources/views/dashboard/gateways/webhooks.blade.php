@extends('layouts.dashboard')

@section('title', 'أحداث الويب هوك')

@section('content')
    <div class="space-y-6">
        <x-ui.page-header title="أحداث الويب هوك">
            <x-ui.button :flat="true" :href="route('dashboard.gateways.index')" variant="secondary" size="md">بوابات الدفع</x-ui.button>
        </x-ui.page-header>

        <livewire:dashboard.webhooks.index />
    </div>
@endsection
