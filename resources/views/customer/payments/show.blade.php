@extends('layouts.app')
@section('title', $payment->psp_ref)
@section('content')
<div class="head"><div><h1>Payment receipt</h1></div><a class="btn ghost" href="{{ route('customer.payments.index') }}">All payments</a></div>
<div class="card receipt">
    <span class="muted">{{ $payment->merchant->business_name }}</span>
    <div class="amt">৳{{ number_format($payment->amount, 2) }}</div>
    @php $t = $payment; @endphp
    @include('customer.partials.pay-status')
    <dl class="kv">
        <dt>Reference</dt><dd class="mono">{{ $payment->psp_ref }}</dd>
        <dt>Date</dt><dd>{{ $payment->paid_at?->format('j F Y, H:i') }}</dd>
        <dt>Paid from</dt><dd>{{ $payment->paymentAccount ? $payment->paymentAccount->label.' '.$payment->paymentAccount->masked() : '—' }}</dd>
        @if ($payment->qrCode)<dt>QR ID</dt><dd class="mono">{{ $payment->qrCode->displayId() }}</dd>@endif
        <dt>Merchant</dt><dd>{{ $payment->merchant->business_name }} · {{ $payment->merchant->city }}</dd>
    </dl>
    <div class="row" style="justify-content:center;margin-top:18px">
        @if ($canDispute) <a class="btn ghost" href="{{ route('customer.disputes.create', ['payment' => $payment->id]) }}">Report a problem</a> @endif
        @if ($saved)
            <form method="post" action="{{ route('customer.merchants.destroy', $payment->merchant_id) }}">@csrf @method('DELETE')<button class="btn ghost">Remove from saved</button></form>
        @else
            <form method="post" action="{{ route('customer.merchants.store') }}">@csrf<input type="hidden" name="merchant_id" value="{{ $payment->merchant_id }}"><button class="btn ghost">Save merchant</button></form>
        @endif
        <a class="btn" href="{{ route('customer.pay.merchant', $payment->merchant_id) }}">Pay again</a>
    </div>
    @foreach ($payment->disputes as $d)
        <p class="small muted" style="margin-top:14px">Dispute <a href="{{ route('customer.disputes.show', $d) }}" class="mono">{{ $d->reference }}</a>: {{ str_replace('_', ' ', $d->status) }}</p>
    @endforeach
</div>
@endsection
