@extends('layouts.app')
@section('title', 'Profile & KYC')
@section('content')
<div class="head"><div><h1>Profile &amp; KYC</h1><p>Your business details, verification status, and the account we pay to.</p></div></div>
@include('merchant.partials.status-banner')
<div class="card kyc">
    <div class="card-h"><h2>Verification</h2><x-badge :status="$merchant->status" /></div>
    <ul>@foreach ($kyc as $item)<li><span class="tick {{ $item['done'] ? 'ok' : '' }}">{{ $item['done'] ? '✓' : '·' }}</span><span>{{ $item['label'] }}</span><span class="spacer"></span><span class="small muted">{{ $item['done'] ? 'Verified' : 'Pending' }}</span></li>@endforeach</ul>
    <p class="small muted" style="margin:10px 0 0">Our onboarding team completes these checks. Keep your details below up to date so they match your documents.</p>
</div>
<form method="post" action="{{ route('merchant.profile.update') }}">
    @csrf @method('PUT')
    @php $v = fn ($k, $src = null) => old($k, data_get($src ?? $merchant, $k)); @endphp
    <div class="grid g2">
        <div class="card">
            <h2>Business &amp; owner</h2>
            <div class="f"><label for="business_name">Business name</label><input id="business_name" name="business_name" value="{{ $v('business_name') }}" required></div>
            <div class="f"><label for="mcc">Category</label>
                <select id="mcc" name="mcc">@foreach (config('bangla_qr.mcc') as $c => $l)<option value="{{ $c }}" @selected($v('mcc') == $c)>{{ $l }}</option>@endforeach</select></div>
            <div class="f"><label for="name">Owner name</label><input id="name" name="name" value="{{ $v('name', $user) }}" required></div>
            <div class="f"><label for="phone">Mobile</label><input id="phone" name="phone" value="{{ $v('phone', $user) }}" required></div>
            <div class="fgrid">
                <div class="f"><label for="trade_license_no">Trade licence no.</label><input id="trade_license_no" name="trade_license_no" value="{{ $v('trade_license_no') }}"></div>
                <div class="f"><label for="nid_no">Owner NID</label><input id="nid_no" name="nid_no" value="{{ $v('nid_no') }}"></div>
            </div>
            <div class="f"><label for="address">Address</label><input id="address" name="address" value="{{ $v('address') }}"></div>
            <div class="f"><label for="city">City</label><input id="city" name="city" value="{{ $v('city') }}" required></div>
            <div class="hint">The business name and city are printed into new QR codes (ASCII, trimmed to 25 and 15 characters).</div>
        </div>
        <div class="card">
            <h2>Bank account for settlement</h2>
            <div class="f"><label for="bank_name">Bank</label><input id="bank_name" name="bank_name" value="{{ $v('bank_name') }}"></div>
            <div class="f"><label for="bank_branch">Branch</label><input id="bank_branch" name="bank_branch" value="{{ $v('bank_branch') }}"></div>
            <div class="f"><label for="bank_account_name">Account name</label><input id="bank_account_name" name="bank_account_name" value="{{ $v('bank_account_name') }}"></div>
            <div class="f"><label for="bank_account_no">Account number</label><input id="bank_account_no" name="bank_account_no" value="{{ $v('bank_account_no') }}"></div>
            <dl class="kv" style="margin-top:18px">
                <dt>Your MDR</dt><dd>{{ rtrim(rtrim(number_format($merchant->mdr_percent, 2), '0'), '.') }}% per successful payment</dd>
            </dl>
        </div>
    </div>
    <button class="btn">Save changes</button>
</form>
@endsection
