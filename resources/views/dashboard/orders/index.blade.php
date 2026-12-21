@extends('layouts.dashboard')

@section('title', 'الطلبات')

@section('content')

    <div class="space-y-6">

        <x-ui.page-header title="الطلبات">

            <x-ui.button :flat="true" type="button" variant="secondary" size="sm">
                <x-icon name="download" class="h-4 w-4" />
                تصدير العرض
            </x-ui.button>

        </x-ui.page-header>

       
    </div>

@endsection
