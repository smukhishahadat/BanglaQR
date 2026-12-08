@extends('layouts.app')
@section('title', 'Transactions')
@section('content')
<div class="head">
    <div><h1>Transactions</h1><p>{{ number_format($totals['count']) }} records · ৳{{ number_format($totals['amount'], 2) }} successful volume · ৳{{ number_format($totals['mdr'], 2) }} MDR</p></div>
    <a class="btn ghost" href="{{ route($role.'.transactions.export', request()->query()) }}">Export CSV</a>
</div>
<div class="card">
    <form class="filters" method="get">
        <div class="q"><label for="q">Search</label><input id="q" name="q" value="{{ request('q') }}" placeholder="Reference, payer account, merchant"></div>
        <div><label for="status">Status</label><select id="status" name="status"><option value="">All</option>@foreach (['success', 'failed'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>@endforeach</select></div>
        <div><label for="channel">Channel</label><select id="channel" name="channel"><option value="">All</option>@foreach (config('bangla_qr.channels') as $k => $v)<option value="{{ $k }}" @selected(request('channel') === $k)>{{ $v }}</option>@endforeach</select></div>
        <div><label for="from">From</label><input id="from" type="date" name="from" value="{{ request('from') }}"></div>
        <div><label for="to">To</label><input id="to" type="date" name="to" value="{{ request('to') }}"></div>
        <div><label for="min">Min amount (৳)</label><input id="min" type="number" min="0" step="1" name="min" value="{{ request('min') }}"></div>
        <button class="btn">Filter</button>
    </form>
    @include('backoffice.partials.transactions-table')
    {{ $transactions->links() }}
</div>
@endsection
