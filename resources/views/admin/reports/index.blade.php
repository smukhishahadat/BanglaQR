@extends('layouts.app')
@section('title', 'Reports')
@section('content')
<div class="head">
    <div><h1>Reports</h1><p>{{ $from->format('j M Y') }} to {{ $to->format('j M Y') }}</p></div>
    <a class="btn ghost" href="{{ route('admin.reports.export', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">Export by merchant (CSV)</a>
</div>
<div class="card">
    <form class="filters" method="get">
        <div><label for="from">From</label><input id="from" type="date" name="from" value="{{ $from->toDateString() }}"></div>
        <div><label for="to">To</label><input id="to" type="date" name="to" value="{{ $to->toDateString() }}"></div>
        <button class="btn">Run report</button>
    </form>
</div>

<div class="stats">
    <div class="stat hi"><span>Successful volume</span><b>{{ \App\Support\Money::compact($summary['volume']) }}</b><small>{{ number_format($summary['ok']) }} payments</small></div>
    <div class="stat"><span>Success rate</span><b>{{ $summary['rate'] }}%</b><small>{{ number_format($summary['failed']) }} failed of {{ number_format($summary['attempts']) }}</small></div>
    <div class="stat"><span>Average payment</span><b>{{ \App\Support\Money::full($summary['avg']) }}</b></div>
    <div class="stat"><span>MDR earned</span><b>{{ \App\Support\Money::compact($summary['mdr']) }}</b></div>
    <div class="stat"><span>Refunds approved</span><b>{{ \App\Support\Money::compact($summary['refunds']) }}</b></div>
    <div class="stat"><span>Paid out to merchants</span><b>{{ \App\Support\Money::compact($summary['paidOut']) }}</b></div>
</div>

<div class="grid g2">
    <div class="card"><h2>By channel</h2>
        <div class="tw"><table>
            <thead><tr><th>Channel</th><th class="num">Attempts</th><th class="num">Success</th><th class="num">Volume</th></tr></thead>
            <tbody>@forelse ($channels as $c)
                <tr><td>{{ config('bangla_qr.channels')[$c->channel] ?? $c->channel }}<div class="sub">{{ config('bangla_qr.sources')[$c->channel] ?? '' }}</div></td><td class="num">{{ number_format($c->attempts) }}</td>
                    <td class="num">{{ $c->attempts ? round($c->ok / $c->attempts * 100, 1) : 0 }}%</td><td class="num">৳{{ number_format($c->volume, 2) }}</td></tr>
            @empty<tr><td colspan="4" class="empty">No payments in this period.</td></tr>@endforelse</tbody>
        </table></div></div>
    <div class="card"><h2>Top merchants by volume</h2>
        <div class="tw"><table>
            <thead><tr><th>Merchant</th><th class="num">Payments</th><th class="num">Volume</th><th class="num">MDR</th></tr></thead>
            <tbody>@forelse ($top as $r)
                <tr><td>@if ($r->merchant)<a href="{{ route('admin.merchants.show', $r->merchant) }}">{{ $r->merchant->business_name }}</a>@else — @endif</td><td class="num">{{ number_format($r->ok) }}</td><td class="num">৳{{ number_format($r->volume, 2) }}</td><td class="num">৳{{ number_format($r->mdr, 2) }}</td></tr>
            @empty<tr><td colspan="4" class="empty">No payments in this period.</td></tr>@endforelse</tbody>
        </table></div></div>
</div>

<div class="card"><h2>Day by day</h2>
    <div class="tw"><table>
        <thead><tr><th>Date</th><th class="num">Attempts</th><th class="num">Successful</th><th class="num">Success rate</th><th class="num">Volume</th></tr></thead>
        <tbody>@forelse ($daily as $d)
            <tr><td>{{ \Illuminate\Support\Carbon::parse($d->day)->format('D, j M Y') }}</td><td class="num">{{ number_format($d->attempts) }}</td><td class="num">{{ number_format($d->ok) }}</td>
                <td class="num">{{ $d->attempts ? round($d->ok / $d->attempts * 100, 1) : 0 }}%</td><td class="num">৳{{ number_format($d->volume, 2) }}</td></tr>
        @empty<tr><td colspan="5" class="empty">No payments in this period.</td></tr>@endforelse</tbody>
    </table></div></div>
@endsection
