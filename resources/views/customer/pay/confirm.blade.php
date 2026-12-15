@extends('layouts.app')
@section('title', 'Confirm payment')
@section('content')
<div class="head"><div><h1>Confirm payment</h1><p>Check the details, then enter your PIN.</p></div><a class="btn ghost" href="{{ route('customer.pay.index') }}">Cancel</a></div>
<div class="card" style="max-width:560px">
    <h2>{{ $merchant->business_name }}</h2>
    <p class="muted" style="margin-top:0">{{ $merchant->business_type }} · {{ $merchant->city }}@if ($qr) · <span class="mono">{{ $qr->displayId() }}</span>@endif</p>

    @if ($accounts->isEmpty())
        <div class="flash warn">You have no verified account to pay from. <a href="{{ route('customer.accounts.index') }}">Link and verify one</a>.</div>
    @elseif (! $profile->hasPin())
        <div class="flash warn">Set a payment PIN before you pay. <a href="{{ route('customer.security.index') }}">Set PIN</a>.</div>
    @else
    <form method="post" action="{{ route('customer.pay.store') }}">
        @csrf
        @if ($amount !== null)
            <div class="receipt" style="max-width:none"><span class="muted">Amount to pay</span><div class="amt">৳{{ number_format($amount, 2) }}</div></div>
        @else
            <div class="f"><label for="amount">Amount (৳)</label><input id="amount" name="amount" type="number" step="0.01" min="1" value="{{ old('amount') }}" required autofocus></div>
        @endif

        <div class="f"><label>Pay from</label>
            @foreach ($accounts as $a)
                <label class="opt"><input type="radio" name="account_id" value="{{ $a->id }}" @checked((int) old('account_id', $accounts->first()->id) === $a->id)>
                    <span><b>{{ $a->label }}</b> {{ $a->masked() }} <span class="small muted">{{ $a->provider }}{{ $a->is_default ? ' · default' : '' }}</span></span></label>
            @endforeach</div>

        <div class="f" style="max-width:220px"><label for="pin">Payment PIN</label><input id="pin" name="pin" type="password" inputmode="numeric" maxlength="6" autocomplete="off" required>
            @error('pin')<div class="err">{{ $message }}</div>@enderror</div>
        <p class="hint">You have ৳{{ number_format($monthLeft, 2) }} left of your ৳{{ number_format((float) $profile->monthly_limit) }} monthly limit.</p>
        <button class="btn" style="margin-top:8px">{{ $amount !== null ? 'Pay ৳'.number_format($amount, 2) : 'Pay' }}</button>
    </form>
    @endif
</div>
@endsection
