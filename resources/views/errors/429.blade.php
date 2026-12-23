@extends('layouts.error')

@section('title', 'طلبات كثيرة')

@section('content')
    <x-errors.page code="429" title="طلبات كثيرة" description="أرسلت طلبات بسرعة كبيرة. انتظر قليلًا ثم حاول مرة أخرى." />
@endsection
