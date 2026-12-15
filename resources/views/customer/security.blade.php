@extends('layouts.app')
@section('title', 'Limits & Security')
@section('content')
@php $pct = (float) $profile->monthly_limit > 0 ? min(100, round($spent / (float) $profile->monthly_limit * 100)) : 0; @endphp
<div class="head"><div><h1>Limits &amp; security</h1><p>Control how much can be paid, and protect every payment with a PIN.</p></div></div>
<div class="grid g2">
    <div class="card">
        <h2>Spending limits</h2>
        <div class="cat"><div><span>৳{{ number_format($spent) }} of ৳{{ number_format((float) $profile->monthly_limit) }} used this month</span><span>{{ $pct }}%</span></div><div class="track" style="display:block"><i style="width:{{ $pct }}%;background:{{ $pct >= 80 ? 'var(--flag)' : 'var(--ink)' }}"></i></div></div>
        <form method="post" action="{{ route('customer.security.limits') }}">@csrf @method('PUT')
            <div class="fgrid">
                <div class="f"><label for="monthly_limit">Monthly limit (৳)</label><input id="monthly_limit" name="monthly_limit" type="number" min="100" max="{{ $maxMonthly }}" value="{{ old('monthly_limit', (int) $profile->monthly_limit) }}" required></div>
                <div class="f"><label for="per_payment_limit">Per-payment limit (৳)</label><input id="per_payment_limit" name="per_payment_limit" type="number" min="100" value="{{ old('per_payment_limit', (int) $profile->per_payment_limit) }}" required></div>
            </div>
            @if ($profile->hasPin())<div class="f" style="max-width:200px"><label for="lim_pin">Your PIN</label><input id="lim_pin" name="pin" type="password" inputmode="numeric" maxlength="6" autocomplete="off" required><div class="hint">Needed to change limits.</div></div>@endif
            <button class="btn">Save limits</button>
        </form>
    </div>

    <div class="card">
        <h2>Payment PIN</h2>
        <p class="muted" style="margin-top:0">{{ $profile->hasPin() ? 'Every payment asks for your PIN. Five wrong tries lock payments for '.config('bangla_qr.customer.pin_lock_minutes').' minutes.' : 'You have not set a PIN yet. You cannot pay until you do.' }}</p>
        <form method="post" action="{{ route('customer.security.pin') }}">@csrf @method('PUT')
            @if ($profile->hasPin())<div class="f" style="max-width:220px"><label for="current_pin">Current PIN</label><input id="current_pin" name="current_pin" type="password" inputmode="numeric" maxlength="6" autocomplete="off" required></div>@endif
            <div class="fgrid">
                <div class="f"><label for="pin">{{ $profile->hasPin() ? 'New PIN' : 'Choose a PIN' }} (4 to 6 digits)</label><input id="pin" name="pin" type="password" inputmode="numeric" maxlength="6" autocomplete="off" required></div>
                <div class="f"><label for="pin_confirmation">Repeat PIN</label><input id="pin_confirmation" name="pin_confirmation" type="password" inputmode="numeric" maxlength="6" autocomplete="off" required></div>
            </div>
            <button class="btn">{{ $profile->hasPin() ? 'Change PIN' : 'Set PIN' }}</button>
        </form>
    </div>

    <div class="card">
        <h2>Pause payments</h2>
        <p class="muted" style="margin-top:0">{{ $profile->payments_paused ? 'Payments are paused. Nothing can be paid from your account.' : 'Lost your phone or see something odd? Pause payments instantly. You can resume any time.' }}</p>
        <form method="post" action="{{ route('customer.security.pause') }}">@csrf<button class="btn {{ $profile->payments_paused ? '' : 'danger' }}">{{ $profile->payments_paused ? 'Resume payments' : 'Pause payments' }}</button></form>
    </div>

    <div class="card">
        <h2>Change password</h2>
        <form method="post" action="{{ route('customer.security.password') }}">@csrf @method('PUT')
            <div class="f"><label for="current_password">Current password</label><input id="current_password" name="current_password" type="password" autocomplete="current-password" required></div>
            <div class="fgrid">
                <div class="f"><label for="password">New password</label><input id="password" name="password" type="password" autocomplete="new-password" required></div>
                <div class="f"><label for="password_confirmation_pw">Repeat</label><input id="password_confirmation_pw" name="password_confirmation" type="password" autocomplete="new-password" required></div>
            </div>
            <button class="btn">Change password</button>
        </form>
    </div>
</div>
@endsection
