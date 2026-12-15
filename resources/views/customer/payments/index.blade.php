@extends('layouts.app')
@section('title', 'Payment History')
@section('content')
<div class="head"><div><h1>Payment history</h1><p>Every payment you have made with BanglaQR.</p></div>
    <a class="btn ghost" href="{{ route('customer.payments.statement') }}">Download statement</a></div>
<div class="card">
    <form class="filters" method="get">
        <div class="q"><label for="q">Search</label><input id="q" name="q" value="{{ request('q') }}" placeholder="Merchant or reference"></div>
        <div><label for="status">Status</label><select id="status" name="status"><option value="">All</option>
            @foreach (['success' => 'Success', 'failed' => 'Failed', 'dispute' => 'Dispute open'] as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach</select></div>
        <div><label for="month">Month</label><input id="month" type="month" name="month" value="{{ request('month') }}"></div>
        <button class="btn">Filter</button>
    </form>
    @include('customer.payments.table')
    {{ $payments->links() }}
</div>
@endsection
