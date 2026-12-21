@extends('layouts.dashboard')

@section('title', 'إضافة مستخدم')

@section('content')

    <div class="space-y-6">

        <x-ui.page-header title="إضافة مستخدم">

            <x-ui.button :flat="true" :href="route('dashboard.users.index')" variant="secondary" size="sm">

                <x-icon name="arrow-right" class="h-4 w-4" />
                العودة للمستخدمين

            </x-ui.button>

        </x-ui.page-header>

       
    </div>
    
@endsection
