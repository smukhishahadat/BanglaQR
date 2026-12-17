@extends('layouts.app')
@section('title', 'Request a refund')
@section('content')
<div class="head"><div><h1>Request a refund</h1><p>Find the payment, choose how much to refund, and send it to our accounts team.</p></div><a class="btn ghost" href="{{ route('merchant.refunds.index') }}">My refunds</a></div>

<div class="card" style="max-width:640px">
    <form method="get" class="row" style="align-items:flex-end">
        <div style="flex:1"><label for="reference">Payment reference</label><input id="reference" name="reference" value="{{ request('reference') }}" placeholder="e.g. TXN-88412" required></div>
        <button class="btn ghost">Find payment</button>
    </form>
    @if ($lookupError) <p class="err" style="margin-top:10px">{{ $lookupError }}</p> @endif
</div>

@if ($txn)
<div class="card" style="max-width:640px">
    <dl class="kv" style="margin-bottom:14px">
        <dt>Payment</dt><dd class="mono">{{ $txn->psp_ref }}</dd>
        <dt>Paid</dt><dd>{{ $txn->paid_at?->format('d M Y, H:i') }} · {{ config('bangla_qr.channels')[$txn->channel] ?? $txn->channel }}</dd>
        <dt>Amount</dt><dd>৳{{ number_format($txn->amount, 2) }}</dd>
        <dt>Still refundable</dt><dd><b>৳{{ number_format($refundable, 2) }}</b></dd>
    </dl>
    @if ($txn->status === 'success' && $refundable > 0)
    <form method="post" action="{{ route('merchant.refunds.store') }}">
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
@else
<div class="card" style="max-width:640px"><h2>Or pick a recent payment</h2>
    @forelse ($recent as $t)
        <div class="row" style="padding:7px 0;border-bottom:1px solid #EDF2EF"><a class="mono" href="{{ route('merchant.refunds.create', ['transaction' => $t->id]) }}"><b>{{ $t->psp_ref }}</b></a><span class="small muted">{{ $t->paid_at?->format('j M, H:i') }}</span><span class="spacer"></span><b>৳{{ number_format($t->amount) }}</b></div>
    @empty <div class="empty">No payments yet.</div> @endforelse
</div>
@endif
@endsection
