@extends('layouts.dashboard')

@section('title', 'الاسترداد')

@section('content')
    <div class="space-y-6">
        <x-ui.page-header title="الاسترداد" />
        <livewire:dashboard.refunds.index />
    </div>
@endsection
