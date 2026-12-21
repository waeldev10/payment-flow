@extends('layouts.dashboard')

@section('title', 'بوابات الدفع')

@section('content')

    
    <div class="space-y-6">

        <x-ui.page-header title="بوابات الدفع">

            <x-ui.button :flat="true" type="button" variant="primary" size="sm">

                <x-icon name="plus" class="h-4 w-4" />
                إضافة بوابة

            </x-ui.button>

        </x-ui.page-header>

       

    </div>

@endsection
