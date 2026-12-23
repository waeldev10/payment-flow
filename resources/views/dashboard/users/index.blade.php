@extends('layouts.dashboard')

@section('title', 'المستخدمون')

@section('content')

    <div class="space-y-6">

        <x-ui.page-header title="جميع المستخدمين">

            <x-ui.button :flat="true" :href="route('dashboard.users.create')" size="md">

                <x-icon name="user-plus" class="h-4 w-4" />
                إضافة مستخدم

            </x-ui.button>

        </x-ui.page-header>

        <livewire:dashboard.users.index />

    </div>

@endsection
