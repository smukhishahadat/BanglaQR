@extends('layouts.app')
@section('title', 'New QR code')
@section('content')
<div class="head"><h1>New QR code</h1><a class="btn ghost" href="{{ route('customer.qr.index') }}">Cancel</a></div>
@include('customer.partials.status-banner')
<div class="card" style="max-width:640px">
    <form method="post" action="{{ route('customer.qr.store') }}">
        @csrf
        <div class="f"><label for="type">Type</label>
            <select id="type" name="type" onchange="document.getElementById('dyn').hidden = this.value !== 'dynamic'">
                <option value="static" @selected(old('type') === 'static')>Static: payer enters the amount</option>
                <option value="dynamic" @selected(old('type') === 'dynamic')>Dynamic: fixed amount for one bill</option>
            </select></div>
        <div class="f"><label for="label">Label</label><input id="label" name="label" value="{{ old('label', 'Counter 1') }}" maxlength="80" required>
            <div class="hint">Only you see this. e.g. “Counter 1”, “Table 4”, “Invoice 1042”.</div></div>
        <div id="dyn" @if (old('type') !== 'dynamic') hidden @endif>
            <div class="fgrid">
                <div class="f"><label for="amount">Amount (৳)</label><input id="amount" name="amount" type="number" step="0.01" min="1" value="{{ old('amount') }}"></div>
                <div class="f"><label for="expires_in">Expires in (minutes)</label><input id="expires_in" name="expires_in" type="number" min="1" max="10080" value="{{ old('expires_in', 30) }}"><div class="hint">Leave empty for no expiry.</div></div>
            </div>
        </div>
        <button class="btn" @disabled(! $merchant->isApproved())>Generate QR</button>
    </form>
</div>
@endsection
