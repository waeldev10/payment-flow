@extends('layouts.dashboard')

@section('title', 'الإشعارات')

@section('content')

    <div class="space-y-6">

        <x-ui.page-header title="الإشعارات" />

        <livewire:notifications.index guard="admin" />

    </div>

@endsection
