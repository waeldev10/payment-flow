@extends('layouts.error')

@section('title', 'الخدمة غير متاحة')

@section('content')
    <x-errors.page code="503" title="الخدمة غير متاحة مؤقتًا" description="الخدمة غير متاحة الآن. انتظر قليلًا ثم حاول مرة أخرى." />
@endsection
