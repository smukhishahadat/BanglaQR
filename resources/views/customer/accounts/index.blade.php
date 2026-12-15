@extends('layouts.app')
@section('title', 'Linked Accounts')
@section('content')
@php $demo = session('demo_code'); @endphp
<div class="head"><div><h1>Linked accounts</h1><p>Wallets and bank accounts you pay from. We keep only the last four digits.</p></div></div>
@if ($demo) <div class="flash warn"><b>Demo mode:</b> your verification code is <span class="mono" style="font-size:1.1rem"><b>{{ $demo['code'] }}</b></span>. In production this is sent by SMS or your bank. It works for 10 minutes.</div> @endif

<div class="grid g2">
    <div class="card">
        <h2>Your accounts</h2>
        @forelse ($accounts as $a)
            <div class="acct" style="flex-wrap:wrap">
                <span class="ic">{{ $a->type === 'wallet' ? 'W' : 'B' }}</span>
                <span class="grow"><b>{{ $a->label }}</b><small>{{ $a->masked() }} · {{ $a->provider }} · {{ $a->holder_name }}</small></span>
                <span class="pill-s {{ $a->isActive() ? '' : 'warn' }}">{{ ! $a->isActive() ? 'Verify' : ($a->is_default ? 'Default' : 'Active') }}</span>
                <div class="row" style="width:100%;margin-left:48px">
                    @if (! $a->isActive())
                        <form method="post" action="{{ route('customer.accounts.verify', $a) }}" class="row">@csrf
                            <input name="code" inputmode="numeric" maxlength="6" placeholder="6-digit code" style="width:140px;padding:5px 9px" required>
                            <button class="btn sm">Verify</button></form>
                        <form method="post" action="{{ route('customer.accounts.resend', $a) }}">@csrf<button class="btn ghost sm">Send a new code</button></form>
                    @elseif (! $a->is_default)
                        <form method="post" action="{{ route('customer.accounts.default', $a) }}">@csrf @method('PATCH')<button class="btn ghost sm">Make default</button></form>
                    @endif
                    <form method="post" action="{{ route('customer.accounts.destroy', $a) }}" onsubmit="return confirm('Remove this account?')">@csrf @method('DELETE')<button class="btn danger sm">Remove</button></form>
                </div>
            </div>
        @empty
            <div class="empty">No accounts linked yet. Add one to start paying.</div>
        @endforelse
        @error('code')<div class="err">{{ $message }}</div>@enderror
    </div>

    <div class="card">
        <h2>Link an account</h2>
        <form method="post" action="{{ route('customer.accounts.store') }}">
            @csrf
            <div class="f"><label for="type">Type</label>
                <select id="type" name="type" onchange="document.getElementById('wallet-p').hidden=this.value!=='wallet';document.getElementById('bank-p').hidden=this.value!=='bank'">
                    <option value="wallet" @selected(old('type', 'wallet') === 'wallet')>Mobile wallet</option><option value="bank" @selected(old('type') === 'bank')>Bank account</option></select></div>
            <div class="f" id="wallet-p" @if (old('type') === 'bank') hidden @endif><label for="wallet">Wallet</label>
                <select id="wallet" onchange="document.getElementById('provider').value=this.value">@foreach ($wallets as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
            <div class="f" id="bank-p" @if (old('type') !== 'bank') hidden @endif><label for="bank">Bank name</label><input id="bank" oninput="document.getElementById('provider').value=this.value" placeholder="e.g. Sonali Bank PLC"></div>
            <input type="hidden" id="provider" name="provider" value="{{ old('provider', array_key_first($wallets)) }}">
            <div class="f"><label for="holder_name">Name on the account</label><input id="holder_name" name="holder_name" value="{{ old('holder_name', auth()->user()->name) }}" required></div>
            <div class="f"><label for="number">Account or wallet number</label><input id="number" name="number" inputmode="numeric" value="{{ old('number') }}" autocomplete="off" required>
                <div class="hint">We keep only the last four digits.</div></div>
            <button class="btn">Link account</button>
        </form>
        @if (! config('bangla_qr.customer.demo_verification'))
            <p class="small muted" style="margin-bottom:0">Verification needs an issuer connection, which is not set up on this system yet.</p>
        @endif
    </div>
</div>
@endsection
