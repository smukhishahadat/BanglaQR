@extends('layouts.app')
@section('title', 'Reports')
@section('content')
<div class="head">
    <div><h1>Reports</h1><p>{{ $from->format('j M Y') }} to {{ $to->format('j M Y') }} · {{ $outlet?->name ?? 'All outlets' }}</p></div>
    <a class="btn ghost" href="{{ route('merchant.reports.export', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">Download CSV</a>
</div>
<div class="card">
    <form class="filters" method="get">
        <div><label for="from">From</label><input id="from" type="date" name="from" value="{{ $from->toDateString() }}"></div>
        <div><label for="to">To</label><input id="to" type="date" name="to" value="{{ $to->toDateString() }}"></div>
        <button class="btn">Run report</button>
    </form>
</div>
<div class="stats">
    <div class="stat hi"><span>Collection</span><b>৳{{ number_format($summary['volume'], 2) }}</b><small>{{ number_format($summary['ok']) }} payments</small></div>
    <div class="stat"><span>Average payment</span><b>৳{{ number_format($summary['avg'], 2) }}</b></div>
    <div class="stat"><span>Fees</span><b>৳{{ number_format($summary['fees'], 2) }}</b></div>
    <div class="stat"><span>Refunds</span><b>৳{{ number_format($summary['refunds'], 2) }}</b></div>
    <div class="stat"><span>Net after fees and refunds</span><b>৳{{ number_format($summary['net'], 2) }}</b></div>
    <div class="stat"><span>Failed payments</span><b>{{ number_format($summary['attempts'] - $summary['ok']) }}</b></div>
</div>
<div class="grid g2">
    @if ($byOutlet->isNotEmpty())
    <div class="card"><h2>By outlet</h2><div class="tw"><table>
        <thead><tr><th>Outlet</th><th class="num">Payments</th><th class="num">Collection</th></tr></thead>
        <tbody>@foreach ($byOutlet as $r)<tr><td>{{ $r->name }}</td><td class="num">{{ number_format($r->ok) }}</td><td class="num">৳{{ number_format($r->volume, 2) }}</td></tr>@endforeach</tbody></table></div></div>
    @endif
    <div class="card"><h2>By counter</h2><div class="tw"><table>
        <thead><tr><th>Counter</th><th class="num">Payments</th><th class="num">Collection</th></tr></thead>
        <tbody>@forelse ($byCashier as $r)<tr><td>{{ $r->name }}</td><td class="num">{{ number_format($r->ok) }}</td><td class="num">৳{{ number_format($r->volume, 2) }}</td></tr>
            @empty<tr><td colspan="3" class="empty">No payments in this period.</td></tr>@endforelse</tbody></table></div></div>
</div>
<div class="card"><h2>Day by day</h2><div class="tw"><table>
    <thead><tr><th>Date</th><th class="num">Payments</th><th class="num">Collection</th><th class="num">Fees</th><th class="num">Net</th></tr></thead>
    <tbody>@forelse ($daily as $d)<tr><td>{{ \Illuminate\Support\Carbon::parse($d->day)->format('D, j M Y') }}</td><td class="num">{{ number_format($d->ok) }}</td><td class="num">৳{{ number_format($d->volume, 2) }}</td><td class="num">৳{{ number_format($d->fees, 2) }}</td><td class="num">৳{{ number_format($d->net, 2) }}</td></tr>
        @empty<tr><td colspan="5" class="empty">No payments in this period.</td></tr>@endforelse</tbody></table></div></div>
@endsection
