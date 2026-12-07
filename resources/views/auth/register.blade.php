@extends('layouts.guest')
@section('title', 'Apply for a merchant account')
@section('content')
    <h2>Apply for a merchant account</h2>
    <p class="muted" style="margin:0 0 20px">Our team reviews every application. You can sign in right away to track its status.</p>
    <form method="post" action="{{ route('register') }}">
        @csrf
        <div class="fgrid">
            <div class="f"><label for="name">Your name</label><input id="name" name="name" value="{{ old('name') }}" required></div>
            <div class="f"><label for="phone">Mobile number</label><input id="phone" name="phone" value="{{ old('phone') }}" placeholder="01XXXXXXXXX" required></div>
            <div class="f"><label for="email">Email</label><input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username"></div>
            <div class="f"></div>
            <div class="f"><label for="password">Password</label><input id="password" name="password" type="password" required autocomplete="new-password"><div class="hint">At least 8 characters.</div></div>
            <div class="f"><label for="password_confirmation">Confirm password</label><input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"></div>
        </div>
        <h3 style="margin:8px 0 12px">Business</h3>
        <div class="fgrid">
            <div class="f"><label for="business_name">Business name</label><input id="business_name" name="business_name" value="{{ old('business_name') }}" required></div>
            <div class="f"><label for="mcc">Business category</label>
                <select id="mcc" name="mcc">@foreach (config('bangla_qr.mcc') as $code => $label)<option value="{{ $code }}" @selected(old('mcc') == $code)>{{ $label }}</option>@endforeach</select></div>
            <div class="f"><label for="trade_license_no">Trade licence no.</label><input id="trade_license_no" name="trade_license_no" value="{{ old('trade_license_no') }}"></div>
            <div class="f"><label for="nid_no">Owner NID</label><input id="nid_no" name="nid_no" value="{{ old('nid_no') }}"></div>
            <div class="f"><label for="address">Address</label><input id="address" name="address" value="{{ old('address') }}"></div>
            <div class="f"><label for="city">City</label><input id="city" name="city" value="{{ old('city', 'Dhaka') }}" required></div>
        </div>
        <button class="btn" style="margin-top:6px">Submit application</button>
        <a href="{{ route('login') }}" class="btn ghost" style="margin-left:6px">I already have an account</a>
    </form>
@endsection
