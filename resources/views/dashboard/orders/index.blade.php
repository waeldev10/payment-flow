@extends('layouts.dashboard')

@section('title', 'الطلبات')

@section('content')

    <div class="space-y-6">

        <x-ui.page-header title="الطلبات" />
        <livewire:dashboard.orders.index />
    </div>

@endsection
