@extends('layouts.app')
@section('title', $dispute->reference)
@section('content')
@php $t = $dispute->transaction; @endphp
<div class="head"><div><h1><span class="mono">{{ $dispute->reference }}</span> <x-badge :status="$dispute->status === 'under_review' ? 'pending' : ($dispute->status === 'open' ? 'requested' : $dispute->status)" /></h1>
    <p>Raised by {{ $dispute->customer->name }} · {{ $dispute->created_at->format('j F Y, H:i') }}</p></div>
    <a class="btn ghost" href="{{ route($role.'.disputes.index') }}">All disputes</a></div>

<div class="grid g2">
    <div class="card"><h2>The complaint</h2>
        <dl class="kv">
            <dt>Reason</dt><dd>{{ $dispute->reasonLabel() }}</dd>
            <dt>Details</dt><dd>{{ $dispute->details ?: '—' }}</dd>
            <dt>Customer</dt><dd>{{ $dispute->customer->name }} · {{ $dispute->customer->email }} · {{ $dispute->customer->phone }}</dd>
            <dt>Payment</dt><dd><span class="mono">{{ $t->psp_ref }}</span> · ৳{{ number_format($t->amount, 2) }} · {{ $t->paid_at?->format('j M Y, H:i') }}</dd>
            <dt>Paid from</dt><dd>{{ $t->paymentAccount ? $t->paymentAccount->label.' '.$t->paymentAccount->masked().' · '.$t->paymentAccount->provider : '—' }}</dd>
            <dt>Merchant</dt><dd><a href="{{ route($role.'.merchants.show', $dispute->merchant_id) }}">{{ $dispute->merchant->business_name }}</a></dd>
            @if ($dispute->handler)<dt>Handled by</dt><dd>{{ $dispute->handler->name }} · {{ $dispute->handled_at?->format('j M Y, H:i') }}</dd>@endif
            @if ($dispute->resolution_note)<dt>Outcome</dt><dd>{{ $dispute->resolution_note }}</dd>@endif
            @if ($dispute->refund)<dt>Refund</dt><dd><a href="{{ route($role.'.refunds.index', ['q' => $dispute->refund->reference]) }}" class="mono">{{ $dispute->refund->reference }}</a> · ৳{{ number_format($dispute->refund->amount, 2) }} · {{ $dispute->refund->status }}</dd>@endif
        </dl>
    </div>

    @if ($dispute->isActive())
    <div class="card"><h2>Decide</h2>
        @if ($dispute->status === 'open')
            <form method="post" action="{{ route($role.'.disputes.review', $dispute) }}" style="margin-bottom:14px">@csrf<button class="btn ghost">Take into review</button></form>
        @endif
        <form method="post" action="{{ route($role.'.disputes.refund', $dispute) }}" style="margin-bottom:16px">@csrf
            <label for="amount">Uphold and refund (up to ৳{{ number_format($refundable, 2) }})</label>
            <div class="row"><input id="amount" name="amount" type="number" step="0.01" min="1" max="{{ $refundable }}" value="{{ old('amount', $refundable) }}" style="max-width:160px" required></div>
            <textarea name="note" rows="2" maxlength="500" placeholder="What you found (the customer sees this)" style="margin-top:8px" required>{{ old('note') }}</textarea>
            <button class="btn" style="margin-top:8px" @disabled($refundable <= 0)>Uphold and request refund</button>
            <div class="hint">The refund goes to accounts for approval. You cannot approve your own request.</div>
        </form>
        <form method="post" id="close-form">@csrf
            <label for="note2">Close without a refund</label>
            <textarea id="note2" name="note" rows="2" maxlength="500" placeholder="Reason (the customer sees this)" required></textarea>
            <div class="row" style="margin-top:8px">
                <button class="btn ghost" formaction="{{ route($role.'.disputes.resolve', $dispute) }}">Resolved, no refund needed</button>
                <button class="btn danger" formaction="{{ route($role.'.disputes.reject', $dispute) }}">Reject dispute</button>
            </div>
        </form>
    </div>
    @endif
</div>
@endsection
