@extends('layouts.app')
@section('title', 'Request a refund')
@section('content')
<div class="head"><h1>Request a refund</h1><a class="btn ghost" href="{{ route('customer.transactions.index') }}">Cancel</a></div>
<div class="card" style="max-width:640px">
    <dl class="kv" style="margin-bottom:14px">
        <dt>Payment</dt><dd class="mono">{{ $txn->psp_ref }}</dd>
        <dt>Paid</dt><dd>{{ $txn->paid_at?->format('d M Y, H:i') }} · {{ config('bangla_qr.channels')[$txn->channel] ?? $txn->channel }}</dd>
        <dt>Amount</dt><dd>৳{{ number_format($txn->amount, 2) }}</dd>
        <dt>Still refundable</dt><dd><b>৳{{ number_format($refundable, 2) }}</b></dd>
    </dl>
    @if ($txn->status === 'success' && $refundable > 0)
    <form method="post" action="{{ route('customer.refunds.store') }}">
        @csrf
        <input type="hidden" name="transaction_id" value="{{ $txn->id }}">
        <div class="f" style="max-width:240px"><label for="amount">Refund amount (৳)</label><input id="amount" name="amount" type="number" step="0.01" min="1" max="{{ $refundable }}" value="{{ old('amount', $refundable) }}" required></div>
        <div class="f"><label for="reason">Reason</label><input id="reason" name="reason" maxlength="255" value="{{ old('reason') }}" required placeholder="e.g. Item returned, double payment"></div>
        <button class="btn">Send request</button>
        <p class="hint" style="margin-top:8px">Refunds must be requested within {{ config('bangla_qr.refunds.window_days') }} days of the payment. The amount is deducted from your next settlement once approved.</p>
    </form>
    @else
        <p class="muted">This payment can't be refunded.</p>
    @endif
</div>
@endsection
