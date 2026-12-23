@extends('layouts.error')

@section('title', 'الصفحة غير موجودة')

@section('content')
    <x-errors.page code="404" title="الصفحة غير موجودة" description="تعذر العثور على الصفحة المطلوبة. قد يكون الرابط غير صحيح أو لم تعد الصفحة متاحة." />
@endsection
