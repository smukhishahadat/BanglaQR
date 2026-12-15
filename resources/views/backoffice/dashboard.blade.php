@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
@php
    $showQr = \Illuminate\Support\Facades\Route::has($role.'.qr.show');
    $labels = ['Total volume' => 'volume', 'Transactions' => 'transactions', 'Active merchants' => 'merchants', 'Success rate' => 'success', 'Pending settlement' => 'pending'];
    $from = now()->subDays($days - 1)->toDateString();
@endphp
<div class="head">
    <div><h1>Dashboard</h1><p>Overview of QR payments and merchants · {{ $days === 7 ? 'last 7 days' : "last {$days} days" }}</p></div>
    <div class="row">
        <form method="get"><select name="days" class="btn ghost" onchange="this.form.submit()" aria-label="Period">
            @foreach ([7 => 'Last 7 days', 14 => 'Last 14 days', 30 => 'Last 30 days'] as $d => $label)<option value="{{ $d }}" @selected($days === $d)>{{ $label }}</option>@endforeach
        </select></form>
        <a class="btn ghost" href="{{ route($role.'.transactions.export', ['from' => $from, 'to' => now()->toDateString()]) }}">Export</a>
        @if (\Illuminate\Support\Facades\Route::has($role.'.qr.create')) <a class="btn" href="{{ route($role.'.qr.create') }}">Generate QR</a> @endif
    </div>
</div>

<div class="stats five">
    @foreach ($labels as $label => $key)
        @php [$value, $note, $tone] = $cards[$key]; @endphp
        <div class="stat"><span>{{ $label }}</span><b>{{ $value }}</b><small class="{{ $tone }}">{{ $note }}</small></div>
    @endforeach
</div>

<div class="dash {{ $showQr ? '' : 'solo' }}">
    <div class="card">
        <h2>Daily payment volume</h2>
        <div class="chart {{ $days > 7 ? 'dense' : '' }}" role="img" aria-label="Successful payment volume per day">
            @foreach ($series as $d)
                <div class="cbar" title="{{ $d['date'] }}: ৳{{ number_format($d['total'], 2) }}">
                    <div class="cb"><i style="height: {{ $d['total'] > 0 ? max(3, round($d['total'] / $max * 100)) : 2 }}%"></i></div>
                    <span>{{ $d['label'] }}</span>
                </div>
            @endforeach
        </div>
    </div>

    @if ($showQr)
    <div class="card qrp">
        <h2 style="text-align:left">Merchant QR preview</h2>
        @if ($qr)
            <div class="qrbox">{!! $qrSvg !!}</div>
            <b>{{ $qr->merchant->business_name }}</b>
            <div class="sub">{{ $qr->displayId() }} · Static QR</div>
            <div class="btns">
                <a class="btn ghost" href="{{ route($role.'.qr.download', $qr) }}">Download</a>
                <a class="btn" href="{{ route($role.'.qr.show', [$qr, 'print' => 1]) }}" target="_blank" rel="noopener">Print</a>
            </div>
        @else
            <div class="empty">No static QR codes yet.@if (\Illuminate\Support\Facades\Route::has($role.'.qr.create')) <a href="{{ route($role.'.qr.create') }}">Generate one</a>@endif</div>
        @endif
    </div>
    @endif
</div>

<div class="dash {{ $showQr ? '' : 'solo' }}">
    <div class="card">
        <div class="card-h"><h2>Recent transactions</h2><a class="small" href="{{ route($role.'.transactions.index') }}">View all</a></div>
        <div class="tw"><table>
            <thead><tr><th>Merchant</th><th>QR ID</th><th>Source</th><th class="num">Amount</th><th>Status</th></tr></thead>
            <tbody>
            @forelse ($recent as $t)
                <tr>
                    <td><a href="{{ route($role.'.merchants.show', $t->merchant_id) }}" style="color:inherit">{{ $t->merchant->business_name }}</a></td>
                    <td class="mono">{{ $t->qr_code_id ? 'BQR-'.str_pad((string) $t->qr_code_id, 7, '0', STR_PAD_LEFT) : '—' }}</td>
                    <td>{{ config('bangla_qr.sources')[$t->channel] ?? 'Other' }}<div class="sub">{{ config('bangla_qr.channels')[$t->channel] ?? $t->channel }}</div></td>
                    <td class="num">৳{{ number_format($t->amount) }}</td>
                    <td><x-badge :status="$t->status" /></td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty">No transactions yet.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>

    <div class="card">
        <h2>Alerts &amp; activity</h2>
        <ul class="alerts">
            @forelse ($alerts as [$level, $text, $url])
                <li><span class="dot {{ $level === 'ok' ? '' : $level }}"></span><a href="{{ $url }}">{{ $text }}</a></li>
            @empty
                <li><span class="dot"></span><span class="muted">All clear. Nothing needs attention.</span></li>
            @endforelse
        </ul>
    </div>
</div>
@endsection
