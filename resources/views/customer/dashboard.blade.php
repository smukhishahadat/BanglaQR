@extends('layouts.app')
@section('title', 'My payments')
@section('content')
@php
    $limit = (float) $profile->monthly_limit;
    $near = $limit > 0 && $spent / $limit >= 0.8;
    $plural = fn ($n, $one, $many) => $n.' '.($n === 1 ? $one : $many);
@endphp
<div class="head">
    <div><h1>My payments</h1><p>Your BanglaQR spending and accounts · {{ now()->format('F Y') }}</p></div>
    <div class="row">
        <a class="btn ghost" href="{{ route('customer.payments.statement') }}">Download statement</a>
        <a class="btn" href="{{ route('customer.pay.index') }}">Scan &amp; Pay</a>
    </div>
</div>

@unless ($ready)
    <div class="flash warn"><b>Finish setting up to start paying.</b>
        @if (! $accounts->contains(fn ($a) => $a->isActive())) <a href="{{ route('customer.accounts.index') }}">Link and verify an account</a>. @endif
        @if (! $profile->hasPin()) <a href="{{ route('customer.security.index') }}">Set a payment PIN</a>. @endif
    </div>
@endunless

<div class="stats four">
    <div class="stat"><span>Spent this month</span><b>৳{{ number_format($spent) }}</b><small class="{{ $near ? 'warn' : '' }}">Limit ৳{{ number_format($limit) }}</small></div>
    <div class="stat"><span>Payments made</span><b>{{ number_format($paymentCount) }}</b><small>{{ $plural($merchantCount, 'merchant', 'merchants') }}</small></div>
    <div class="stat"><span>Linked accounts</span><b>{{ $accounts->count() }}</b><small>{{ $plural($wallets, 'wallet', 'wallets') }} · {{ $plural($banks, 'bank', 'banks') }}</small></div>
    <div class="stat"><span>Open disputes</span><b>{{ $openDisputes }}</b><small class="{{ $openDisputes ? 'warn' : '' }}">{{ $reviewing ? 'Under review' : ($openDisputes ? 'Awaiting review' : 'None open') }}</small></div>
</div>

<div class="trio">
    <div class="card scan">
        <h2 style="text-align:left">Scan &amp; Pay</h2>
        <a class="viewfinder" href="{{ route('customer.pay.index') }}" aria-label="Open the scanner"></a>
        <p class="hint muted">Point your camera at a BanglaQR code</p>
        @include('customer.partials.scan-form')
    </div>

    <div class="card">
        <h2>Spending by category</h2>
        @php $colors = ['var(--ink)', 'var(--flag)', '#4B5753', 'var(--bar)']; @endphp
        @forelse ($categories as $i => $c)
            <div class="cat"><div><span>{{ $c['label'] }} · {{ $c['pct'] }}%</span></div><div class="track" style="display:block"><i style="width:{{ $c['pct'] }}%;background:{{ $colors[$i % 4] }}"></i></div></div>
        @empty
            <div class="empty">Nothing spent this month yet.</div>
        @endforelse
    </div>

    <div class="card">
        <div class="card-h"><h2>Linked accounts</h2><a class="small" href="{{ route('customer.accounts.index') }}">Manage</a></div>
        @forelse ($accounts->take(4) as $a)
            <div class="acct">
                <span class="ic">{{ $a->type === 'wallet' ? 'W' : 'B' }}</span>
                <span class="grow"><b>{{ $a->label }}</b><small>{{ $a->masked() }}</small></span>
                <span class="pill-s {{ $a->isActive() ? '' : 'warn' }}">{{ ! $a->isActive() ? 'Verify' : ($a->is_default ? 'Default' : 'Active') }}</span>
            </div>
        @empty
            <div class="empty">No accounts linked. <a href="{{ route('customer.accounts.index') }}">Link one</a>.</div>
        @endforelse
    </div>
</div>

<div class="card">
    <div class="card-h"><h2>Payment history</h2><a class="small" href="{{ route('customer.payments.index') }}">View all</a></div>
    @include('customer.payments.table', ['payments' => $recent])
</div>
@endsection
