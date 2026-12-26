@extends('layouts.dashboard')

@section('title', 'المدفوعات')

@section('content')
    <div class="space-y-6">
        <x-ui.page-header title="المدفوعات" />
        <livewire:dashboard.payments.index />
    </div>
@endsection
