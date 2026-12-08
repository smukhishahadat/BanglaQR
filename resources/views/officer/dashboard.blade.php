@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
<div class="head">
    <div><h1>Acquiring operations</h1><p>{{ now()->format('l, d F Y') }}</p></div>
    <div class="row">
        <a class="btn ghost" href="{{ route('officer.exceptions.index') }}">All exceptions</a>
        <a class="btn" href="{{ route('officer.settlements.index', ['status' => 'pending']) }}">Process payouts</a>
    </div>
</div>

<div class="stats">
    <div class="stat hi"><span>Volume today ({{ $stats['count'] }} payments)</span><b>৳{{ number_format($stats['today'], 2) }}</b></div>
    <div class="stat"><span>Failure rate, 7 days</span><b>{{ $stats['failRate'] }}%</b></div>
    <div class="stat"><span>Not yet batched (net)</span><b>৳{{ number_format($stats['unsettled'], 2) }}</b></div>
    <div class="stat"><span>Payouts waiting ({{ $stats['payoutCount'] }})</span><b>৳{{ number_format($stats['payoutNet'], 2) }}</b></div>
    <div class="stat"><span>Merchants flagged, 7 days</span><b>{{ $flagged->count() }}</b></div>
    <div class="stat"><span>Suspended merchants</span><b>{{ $stats['suspended'] }}</b></div>
</div>

<div class="card">
    <div class="card-h"><h2>Oldest payouts waiting</h2><a class="small" href="{{ route('officer.settlements.index', ['status' => 'pending']) }}">Open settlements</a></div>
    <div class="tw">
    <table>
        <thead><tr><th>Reference</th><th>Merchant</th><th>Period end</th><th class="num">Payments</th><th class="num">Net payout</th></tr></thead>
        <tbody>
        @forelse ($payouts as $s)
            <tr>
                <td class="mono">{{ $s->reference }}</td>
                <td><a href="{{ route('officer.merchants.show', $s->merchant_id) }}">{{ $s->merchant->business_name }}</a>
                    <div class="small muted">{{ $s->merchant->bank_name }} {{ $s->merchant->bank_account_no ? '· '.$s->merchant->bank_account_no : '' }}</div></td>
                <td class="small">{{ $s->period_end?->format('d M Y') }}</td>
                <td class="num">{{ $s->txn_count }}</td>
                <td class="num"><b>৳{{ number_format($s->net_amount, 2) }}</b></td>
            </tr>
        @empty
            <tr><td colspan="5" class="empty">Nothing waiting. Generate new batches from Settlements.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</div>

@include('officer.partials.exceptions', ['flagged' => $flagged->take(5), 'highValue' => $highValue->take(5)])
@endsection
