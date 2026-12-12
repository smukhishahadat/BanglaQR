@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
<div class="head">
    <div><h1>Accounts</h1><p>{{ now()->format('l, d F Y') }}</p></div>
    <div class="row">
        <a class="btn ghost" href="{{ route('accounts.refunds.index', ['status' => 'requested']) }}">Refund requests</a>
        <a class="btn" href="{{ route('accounts.settlements.index', ['status' => 'pending']) }}">Approve settlements</a>
    </div>
</div>

<h2 style="margin-bottom:10px">Settlements</h2>
<div class="stats">
    <div class="stat hi"><span>Awaiting approval ({{ $settle['pending'][0] }})</span><b>৳{{ number_format($settle['pending'][1], 2) }}</b></div>
    <div class="stat"><span>Approved, to pay ({{ $settle['approved'][0] }})</span><b>৳{{ number_format($settle['approved'][1], 2) }}</b></div>
    <div class="stat"><span>On hold ({{ $settle['held'][0] }})</span><b>৳{{ number_format($settle['held'][1], 2) }}</b></div>
    <div class="stat"><span>Paid, last 30 days</span><b>৳{{ number_format($settle['paid30'], 2) }}</b></div>
</div>

<h2 style="margin-bottom:10px">Refunds</h2>
<div class="stats">
    <div class="stat hi"><span>Requested ({{ $refund['requested'][0] }})</span><b>৳{{ number_format($refund['requested'][1], 2) }}</b></div>
    <div class="stat"><span>Approved, payer not yet refunded ({{ $refund['toPay'][0] }})</span><b>৳{{ number_format($refund['toPay'][1], 2) }}</b></div>
    <div class="stat"><span>To recover from merchants</span><b>৳{{ number_format($refund['recoverable'], 2) }}</b></div>
    <div class="stat"><span>Refunded, last 30 days</span><b>৳{{ number_format($refund['refunded30'], 2) }}</b></div>
</div>

<div class="grid g2">
    <div class="card">
        <div class="card-h"><h2>Settlements to action</h2><a class="small" href="{{ route('accounts.settlements.index') }}">All</a></div>
        @forelse ($queue as $s)
            <div class="row" style="padding:8px 0;border-bottom:1px solid #EDF2EF">
                <div><a href="{{ route('accounts.settlements.show', $s) }}"><b>{{ $s->merchant->business_name }}</b></a><div class="small muted mono">{{ $s->reference }}</div></div>
                <span class="spacer"></span><div class="right"><b>৳{{ number_format($s->net_amount, 2) }}</b><div><x-badge :status="$s->status" /></div></div>
            </div>
        @empty <div class="empty">Nothing waiting.</div> @endforelse
    </div>
    <div class="card">
        <div class="card-h"><h2>Refunds to action</h2><a class="small" href="{{ route('accounts.refunds.index') }}">All</a></div>
        @forelse ($requests as $r)
            <div class="row" style="padding:8px 0;border-bottom:1px solid #EDF2EF">
                <div><a href="{{ route('accounts.refunds.show', $r) }}"><b>{{ $r->merchant->business_name }}</b></a><div class="small muted">{{ \Illuminate\Support\Str::limit($r->reason, 50) }}</div></div>
                <span class="spacer"></span><div class="right"><b>৳{{ number_format($r->amount, 2) }}</b><div><x-badge :status="$r->status" /></div></div>
            </div>
        @empty <div class="empty">Nothing waiting.</div> @endforelse
    </div>
</div>
@endsection
