@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
<div class="head">
    <div><h1>{{ $merchant->business_name }}</h1><p>Merchant code <span class="mono">{{ $merchant->merchant_code }}</span> · <x-badge :status="$merchant->status" /></p></div>
    @if ($merchant->isApproved()) <a class="btn" href="{{ route('customer.qr.create') }}">New QR code</a> @endif
</div>
@include('customer.partials.status-banner')

<div class="stats">
    <div class="stat hi"><span>Sales today</span><b>৳{{ number_format($stats['today'], 2) }}</b></div>
    <div class="stat"><span>Sales this month ({{ $stats['count'] }} payments)</span><b>৳{{ number_format($stats['month'], 2) }}</b></div>
    <div class="stat"><span>Awaiting settlement (net)</span><b>৳{{ number_format($stats['unsettled'], 2) }}</b></div>
    <div class="stat"><span>Paid out to your bank</span><b>৳{{ number_format($stats['settled'], 2) }}</b></div>
</div>

<div class="card">
    <div class="card-h"><h2>Recent payments</h2><a class="small" href="{{ route('customer.transactions.index') }}">All transactions</a></div>
    <div class="tw">
    <table>
        <thead><tr><th>Paid at</th><th>Reference</th><th>Channel</th><th>Payer</th><th>Status</th><th class="num">Amount</th><th class="num">Net</th></tr></thead>
        <tbody>
        @forelse ($recent as $t)
            <tr>
                <td class="small">{{ $t->paid_at?->format('d M, H:i') }}</td><td class="mono">{{ $t->psp_ref }}</td>
                <td>{{ config('bangla_qr.channels')[$t->channel] ?? $t->channel }}</td>
                <td class="small">{{ $t->payer_account ? '•••'.substr($t->payer_account, -4) : '—' }}</td>
                <td><x-badge :status="$t->status" /></td>
                <td class="num">৳{{ number_format($t->amount, 2) }}</td><td class="num">৳{{ number_format($t->net_amount, 2) }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">
                @if ($qrCount) No payments yet. Put your QR code at the counter and they will appear here.
                @else Create a QR code to start accepting payments. @endif
            </td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</div>
@endsection
