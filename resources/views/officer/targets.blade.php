@extends('layouts.app')
@section('title', 'Targets & Commission')
@section('content')
<div class="head"><div><h1>Targets &amp; commission</h1><p>{{ $profile->employee_id }} · {{ $profile->location() }}</p></div></div>
<div class="stats">
    <div class="stat hi"><span>{{ $current['month']->format('F') }} target</span><b>{{ $current['progress'] !== null ? $current['progress'].'%' : '—' }}</b><small>{{ $current['target'] ? $current['approvals'].' of '.$current['target'].' approvals' : 'No target set' }}</small></div>
    <div class="stat"><span>Applications</span><b>{{ $current['applications'] }}</b></div>
    <div class="stat"><span>Approvals</span><b>{{ $current['approvals'] }}</b><small>{{ $current['rate'] }}% approval rate</small></div>
    <div class="stat"><span>QR codes issued</span><b>{{ $current['qr'] }}</b></div>
    <div class="stat"><span>Commission so far</span><b>৳{{ number_format($current['commission'], 2) }}</b></div>
</div>
<div class="card"><h2>Last six months</h2>
    <div class="tw"><table>
        <thead><tr><th>Month</th><th class="num">Applications</th><th class="num">Approvals</th><th class="num">QR codes</th><th class="num">Target</th><th class="num">Achieved</th><th class="num">Commission</th></tr></thead>
        <tbody>@foreach ($months as $m)
            <tr><td>{{ $m['month']->format('F Y') }}</td><td class="num">{{ $m['applications'] }}</td><td class="num">{{ $m['approvals'] }}</td><td class="num">{{ $m['qr'] }}</td>
                <td class="num">{{ $m['target'] ?: '—' }}</td><td class="num">{{ $m['progress'] !== null ? $m['progress'].'%' : '—' }}</td><td class="num">৳{{ number_format($m['commission'], 2) }}</td></tr>
        @endforeach</tbody>
    </table></div>
    <p class="small muted" style="margin-bottom:0">Commission is ৳{{ number_format((float) $profile->commission_per_approval, 2) }} per approved merchant plus ৳{{ number_format((float) $profile->commission_per_qr, 2) }} per QR you issue. These are estimates for your reference; payroll is handled separately. Your target and rates are set by an administrator.</p>
</div>
@endsection
