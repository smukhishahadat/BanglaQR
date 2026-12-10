@extends('layouts.app')
@section('title', $merchant ? 'Edit onboarding' : 'Onboard a merchant')
@section('content')
@php
    $v = fn ($k) => old($k, $values[$k] ?? null);
    $returned = $merchant?->status === 'returned';
@endphp
<div class="head">
    <div><h1>{{ $merchant ? $merchant->business_name : 'Onboard a merchant' }}</h1>
        <p>Prepare the application on the merchant's behalf. The onboarding manager reviews it after you submit.</p></div>
    <a class="btn ghost" href="{{ $merchant ? route($role.'.onboarding.show', $merchant) : route($role.'.onboarding.index') }}">Cancel</a>
</div>

@if ($returned)
    <div class="flash back"><b>Sent back by the onboarding manager.</b> {{ $merchant->review_note }}</div>
@endif

<form method="post" action="{{ $merchant ? route($role.'.onboarding.update', $merchant) : route($role.'.onboarding.store') }}">
    @csrf
    @if ($merchant) @method('PUT') @endif

    <div class="grid g2">
        <div class="card">
            <h2>Owner and login</h2>
            <div class="f"><label for="owner_name">Owner name</label><input id="owner_name" name="owner_name" value="{{ $v('owner_name') }}" required></div>
            <div class="fgrid">
                <div class="f"><label for="email">Email (merchant login)</label><input id="email" name="email" type="email" value="{{ $v('email') }}" required autocomplete="off"></div>
                <div class="f"><label for="phone">Mobile</label><input id="phone" name="phone" value="{{ $v('phone') }}" placeholder="01XXXXXXXXX"></div>
            </div>
            <div class="f"><label for="password">{{ $merchant ? 'New password (leave blank to keep)' : 'Initial password' }}</label>
                <input id="password" name="password" type="password" autocomplete="new-password" @required(! $merchant)>
                <div class="hint">Share it with the merchant securely. They can only issue QR codes after approval.</div></div>

            <h2 style="margin-top:20px">Business</h2>
            <div class="f"><label for="business_name">Business name</label><input id="business_name" name="business_name" value="{{ $v('business_name') }}" required></div>
            <div class="f"><label for="mcc">Category</label>
                <select id="mcc" name="mcc">@foreach (config('bangla_qr.mcc') as $c => $l)<option value="{{ $c }}" @selected($v('mcc') == $c)>{{ $l }}</option>@endforeach</select></div>
            <div class="fgrid">
                <div class="f"><label for="trade_license_no">Trade licence no.</label><input id="trade_license_no" name="trade_license_no" value="{{ $v('trade_license_no') }}"></div>
                <div class="f"><label for="nid_no">Owner NID</label><input id="nid_no" name="nid_no" value="{{ $v('nid_no') }}"></div>
            </div>
            <div class="f"><label for="address">Address</label><input id="address" name="address" value="{{ $v('address') }}"></div>
            <div class="f"><label for="city">City</label><input id="city" name="city" value="{{ $v('city') }}" required></div>
        </div>

        <div>
            <div class="card">
                <h2>Settlement bank account</h2>
                <div class="f"><label for="bank_name">Bank</label><input id="bank_name" name="bank_name" value="{{ $v('bank_name') }}"></div>
                <div class="f"><label for="bank_branch">Branch</label><input id="bank_branch" name="bank_branch" value="{{ $v('bank_branch') }}"></div>
                <div class="f"><label for="bank_account_name">Account name</label><input id="bank_account_name" name="bank_account_name" value="{{ $v('bank_account_name') }}"></div>
                <div class="f"><label for="bank_account_no">Account number</label><input id="bank_account_no" name="bank_account_no" value="{{ $v('bank_account_no') }}"></div>
            </div>
            <div class="card">
                <h2>Pricing and notes</h2>
                <div class="f" style="max-width:220px"><label for="proposed_mdr">Proposed MDR (%)</label>
                    <input id="proposed_mdr" name="proposed_mdr" type="number" step="0.01" min="{{ config('bangla_qr.onboarding.mdr_min') }}" max="{{ config('bangla_qr.onboarding.mdr_max') }}" value="{{ $v('proposed_mdr') }}">
                    <div class="hint">{{ config('bangla_qr.onboarding.mdr_min') }}% to {{ config('bangla_qr.onboarding.mdr_max') }}%. The manager makes the final call.</div></div>
                <div class="f"><label for="maker_note">Note for the manager (optional)</label><textarea id="maker_note" name="maker_note" rows="3" maxlength="500">{{ old('maker_note') }}</textarea></div>
            </div>
        </div>
    </div>

    <div class="row">
        <button class="btn ghost" name="intent" value="draft">{{ $returned ? 'Save changes' : 'Save draft' }}</button>
        <button class="btn" name="intent" value="submit">{{ $returned ? 'Resubmit to manager' : 'Submit to onboarding manager' }}</button>
    </div>
    <p class="hint" style="margin-top:8px">A draft only needs the owner, login and business name. Submitting needs every field except branch.</p>
</form>
@endsection
