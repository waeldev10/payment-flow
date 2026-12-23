@extends('layouts.error')

@section('title', 'غير مصرح')

@section('content')
    <x-errors.page code="403" title="غير مصرح" description="ليس لديك صلاحية الوصول إلى هذه الصفحة." />
@endsection
