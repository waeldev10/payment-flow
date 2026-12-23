@extends('layouts.error')

@section('title', 'انتهت صلاحية الصفحة')

@section('content')
    <x-errors.page code="419" title="انتهت صلاحية الصفحة" description="انتهت صلاحية الجلسة. حدّث الصفحة ثم أعد المحاولة." />
@endsection
