@extends('layouts.dashboard')

@section('title', 'سلة المحذوفات')

@section('content')
    <div class="space-y-6">
        <x-ui.page-header title="سلة المحذوفات" />

        <livewire:dashboard.trash.index />
    </div>
@endsection
