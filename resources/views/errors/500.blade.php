@extends('layouts.error')

@section('title', 'حدث خطأ')

@section('content')
    <x-errors.page code="500" title="حدث خطأ" description="تعذر إكمال طلبك بسبب خطأ داخلي. حاول مرة أخرى لاحقًا." />
@endsection
