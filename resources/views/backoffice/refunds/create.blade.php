@extends('layouts.app')
@section('title', 'Raise a refund')
@section('content')
<div class="head"><div><h1>Raise a refund</h1><p>Find the original payment by its PSP reference.</p></div>
    <a class="btn ghost" href="{{ route($role.'.refunds.index') }}">Cancel</a></div>

<div class="card" style="max-width:640px">
    <form method="get" class="row" style="align-items:flex-end">
        <div style="flex:1"><label for="reference">Payment reference</label><input id="reference" name="reference" value="{{ request('reference') }}" placeholder="e.g. PSP123456" required></div>
        <button class="btn ghost">Find payment</button>
    </form>
    @if ($lookupError) <p class="err" style="margin-top:10px">{{ $lookupError }}</p> @endif
</div>

@if ($txn)
<div class="card" style="max-width:640px">
    <h2>{{ $txn->merchant->business_name }}</h2>
    <dl class="kv" style="margin-bottom:14px">
        <dt>Payment</dt><dd class="mono">{{ $txn->psp_ref }}</dd>
        <dt>Paid</dt><dd>{{ $txn->paid_at?->format('d M Y, H:i') }} · {{ config('bangla_qr.channels')[$txn->channel] ?? $txn->channel }} · <x-badge :status="$txn->status" /></dd>
        <dt>Amount</dt><dd>৳{{ number_format($txn->amount, 2) }}</dd>
        <dt>Still refundable</dt><dd><b>৳{{ number_format($refundable, 2) }}</b></dd>
    </dl>
    @if ($txn->status === 'success' && $refundable > 0)
    <form method="post" action="{{ route($role.'.refunds.store') }}">
        @csrf
        <input type="hidden" name="transaction_id" value="{{ $txn->id }}">
        <div class="fgrid">
            <div class="f"><label for="amount">Refund amount (৳)</label><input id="amount" name="amount" type="number" step="0.01" min="1" max="{{ $refundable }}" value="{{ old('amount', $refundable) }}" required></div>
        </div>
        <div class="f"><label for="reason">Reason</label><input id="reason" name="reason" maxlength="255" value="{{ old('reason') }}" required></div>
        <button class="btn">Send to accounts</button>
    </form>
    @else
        <p class="muted">This payment can't be refunded: only successful payments with an amount left can be.</p>
    @endif
</div>
@endif
@endsection
