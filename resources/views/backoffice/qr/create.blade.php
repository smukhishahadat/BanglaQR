@extends('layouts.app')
@section('title', 'Generate QR')
@section('content')
<div class="head"><div><h1>Generate QR</h1><p>Issue a Bangla QR for an approved merchant.</p></div>
    <a class="btn ghost" href="{{ route($role.'.qr.index') }}">Cancel</a></div>
<div class="card" style="max-width:640px">
    <form method="post" action="{{ route($role.'.qr.store') }}">
        @csrf
        <div class="f"><label for="merchant_id">Merchant</label>
            <select id="merchant_id" name="merchant_id" required><option value="">Choose a merchant…</option>
                @foreach ($merchants as $m)<option value="{{ $m->id }}" @selected(old('merchant_id', request('merchant')) == $m->id)>{{ $m->business_name }} ({{ $m->merchant_code }})</option>@endforeach</select></div>
        <div class="f"><label for="type">Type</label>
            <select id="type" name="type" onchange="document.getElementById('dyn').hidden = this.value !== 'dynamic'">
                <option value="static" @selected(old('type') !== 'dynamic')>Static: payer enters the amount</option>
                <option value="dynamic" @selected(old('type') === 'dynamic')>Dynamic: fixed amount for one bill</option></select></div>
        <div class="f"><label for="label">Label</label><input id="label" name="label" value="{{ old('label', 'Counter 1') }}" maxlength="80" required></div>
        <div id="dyn" @if (old('type') !== 'dynamic') hidden @endif>
            <div class="fgrid">
                <div class="f"><label for="amount">Amount (৳)</label><input id="amount" name="amount" type="number" step="0.01" min="1" value="{{ old('amount') }}"></div>
                <div class="f"><label for="expires_in">Expires in (minutes)</label><input id="expires_in" name="expires_in" type="number" min="1" max="10080" value="{{ old('expires_in', 30) }}"></div>
            </div>
        </div>
        <button class="btn">Generate QR</button>
    </form>
</div>
@endsection
