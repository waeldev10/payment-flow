@extends('layouts.app')

@section('title', 'المنتجات')

@section('content')
    <section class="mx-auto w-full max-w-7xl px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
        <x-ui.page-header title="المنتجات" description="تصفح المنتجات المتاحة في المتجر." />
        <div class="mt-6">
            <livewire:storefront.products.index />
        </div>
    </section>
@endsection
