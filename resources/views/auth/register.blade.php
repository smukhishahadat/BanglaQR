@extends('layouts.guest')
@section('title', 'Apply for a merchant account')
@section('content')
    <div class="onboard-head">
        <p class="eyebrow">Merchant onboarding</p>
        <h2>Apply for a merchant account</h2>
        <p class="muted">Submit your business and settlement details. Our team reviews every application.</p>
    </div>

    <div class="onboard-progress" aria-label="Application sections">
        <span class="active"><b>1</b> Owner</span>
        <i></i>
        <span><b>2</b> Business</span>
        <i></i>
        <span><b>3</b> Bank</span>
    </div>

    <form method="post" action="{{ route('register') }}" class="onboard-form">
        @csrf
        <fieldset class="onboard-section">
            <legend><span>1</span> Owner account</legend>
            <div class="fgrid">
                <div class="f"><label for="name">Your name</label><input id="name" name="name" value="{{ old('name') }}" placeholder="Full name" required></div>
                <div class="f"><label for="phone">Mobile number</label><input id="phone" name="phone" value="{{ old('phone') }}" placeholder="01XXXXXXXXX" required></div>
                <div class="f"><label for="email">Email</label><input id="email" name="email" type="email" value="{{ old('email') }}" placeholder="you@example.com" required autocomplete="username"></div>
                <div class="f"></div>
                <div class="f"><label for="password">Password</label><input id="password" name="password" type="password" required autocomplete="new-password"><div class="hint">At least 8 characters</div></div>
                <div class="f"><label for="password_confirmation">Confirm password</label><input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"></div>
            </div>
        </fieldset>

        <fieldset class="onboard-section">
            <legend><span>2</span> Business details</legend>
            <div class="fgrid">
                <div class="f"><label for="business_name">Business name</label><input id="business_name" name="business_name" value="{{ old('business_name') }}" placeholder="Trading name" required></div>
                <div class="f"><label for="mcc">Business category</label>
                    <select id="mcc" name="mcc">@foreach (config('bangla_qr.mcc') as $code => $label)<option value="{{ $code }}" @selected(old('mcc') == $code)>{{ $label }}</option>@endforeach</select></div>
                <div class="f"><label for="trade_license_no">Trade licence no. <span class="optional">Optional</span></label><input id="trade_license_no" name="trade_license_no" value="{{ old('trade_license_no') }}"></div>
                <div class="f"><label for="nid_no">Owner NID <span class="optional">Optional</span></label><input id="nid_no" name="nid_no" value="{{ old('nid_no') }}"></div>
                <div class="f"><label for="address">Address <span class="optional">Optional</span></label><input id="address" name="address" value="{{ old('address') }}"></div>
                <div class="f"><label for="city">City</label><input id="city" name="city" value="{{ old('city', 'Dhaka') }}" required></div>
            </div>
        </fieldset>

        <fieldset class="onboard-section">
            <legend><span>3</span> Settlement bank <span class="optional">Optional</span></legend>
            <div class="fgrid">
                <div class="f"><label for="bank_name">Bank name</label><input id="bank_name" name="bank_name" value="{{ old('bank_name') }}" placeholder="e.g. BRAC Bank"></div>
                <div class="f"><label for="bank_branch">Branch</label><input id="bank_branch" name="bank_branch" value="{{ old('bank_branch') }}" placeholder="Branch name"></div>
                <div class="f"><label for="bank_account_name">Account name</label><input id="bank_account_name" name="bank_account_name" value="{{ old('bank_account_name') }}" placeholder="Name on account"></div>
                <div class="f"><label for="bank_account_no">Account number</label><input id="bank_account_no" name="bank_account_no" value="{{ old('bank_account_no') }}" placeholder="Account number"></div>
            </div>
        </fieldset>

        <div class="onboard-actions">
            <button class="btn">Submit application</button>
            <a href="{{ route('login') }}" class="btn ghost">I already have an account</a>
        </div>
    </form>
@endsection
