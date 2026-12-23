@extends('layouts.dashboard')

@section('title', 'لوحة التحكم - الرئيسية')

@section('content')

 
    <div class="space-y-6">

        <x-ui.page-header title="لوحة التحكم">

            <x-ui.button :flat="true" :href="route('dashboard.products.create')" size="md">

                <x-icon name="plus" class="h-4 w-4" />
                إضافة منتج
                
            </x-ui.button>

        </x-ui.page-header>

     

    </div>

@endsection
