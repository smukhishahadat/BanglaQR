@extends('layouts.app')
@section('title', $dispute->reference)
@section('content')
<div class="head"><div><h1><span class="mono">{{ $dispute->reference }}</span></h1><p>Raised {{ $dispute->created_at->format('j F Y') }}</p></div><a class="btn ghost" href="{{ route('customer.disputes.index') }}">All disputes</a></div>
@if ($dispute->status === 'resolved') <div class="flash"><b>Resolved.</b> {{ $dispute->resolution_note }}@if ($dispute->refund) Your refund is {{ $dispute->refund->status }}.@endif</div>
@elseif ($dispute->status === 'rejected') <div class="flash bad"><b>Not upheld.</b> {{ $dispute->resolution_note }}</div>
@elseif ($dispute->status === 'under_review') <div class="flash warn"><b>Under review.</b> We are looking into it.</div>
@else <div class="flash warn"><b>Received.</b> We will start reviewing it soon.</div> @endif
<div class="card" style="max-width:640px"><dl class="kv">
    <dt>Reason</dt><dd>{{ $dispute->reasonLabel() }}</dd>
    @if ($dispute->details)<dt>Your details</dt><dd>{{ $dispute->details }}</dd>@endif
    <dt>Payment</dt><dd><a href="{{ route('customer.payments.show', $dispute->transaction) }}" class="mono">{{ $dispute->transaction->psp_ref }}</a> · ৳{{ number_format($dispute->transaction->amount, 2) }}</dd>
    <dt>Merchant</dt><dd>{{ $dispute->merchant->business_name }}</dd>
    @if ($dispute->refund)<dt>Refund</dt><dd><span class="mono">{{ $dispute->refund->reference }}</span> · ৳{{ number_format($dispute->refund->amount, 2) }} · {{ $dispute->refund->status }}</dd>@endif
</dl></div>
@endsection
