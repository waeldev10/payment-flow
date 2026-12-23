@extends('layouts.error')

@section('title', 'يتطلب تسجيل الدخول')

@section('content')
    <x-errors.page code="401" title="يتطلب تسجيل الدخول" description="سجّل الدخول للمتابعة إلى الصفحة المطلوبة." />
@endsection
