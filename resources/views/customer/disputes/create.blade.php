@extends('layouts.app')
@section('title', 'Report a problem')
@section('content')
<div class="head"><div><h1>Report a problem</h1><p>Tell us what went wrong. We will review it and update you here.</p></div><a class="btn ghost" href="{{ route('customer.payments.show', $payment) }}">Cancel</a></div>
<div class="card" style="max-width:600px">
    <dl class="kv" style="margin-bottom:14px"><dt>Payment</dt><dd><span class="mono">{{ $payment->psp_ref }}</span> · ৳{{ number_format($payment->amount, 2) }}</dd><dt>Merchant</dt><dd>{{ $payment->merchant->business_name }}</dd><dt>Date</dt><dd>{{ $payment->paid_at?->format('j F Y, H:i') }}</dd></dl>
    <form method="post" action="{{ route('customer.disputes.store') }}">@csrf
        <input type="hidden" name="transaction_id" value="{{ $payment->id }}">
        <div class="f"><label for="reason">What happened?</label><select id="reason" name="reason" required>@foreach (config('bangla_qr.dispute_reasons') as $k => $v)<option value="{{ $k }}" @selected(old('reason') === $k)>{{ $v }}</option>@endforeach</select></div>
        <div class="f"><label for="details">Details (optional)</label><textarea id="details" name="details" rows="4" maxlength="1000">{{ old('details') }}</textarea></div>
        <button class="btn">Raise dispute</button>
    </form>
</div>
@endsection
