@extends('layouts.app')
@section('title', $merchant->business_name)
@section('content')
@php $isAdmin = $role === 'admin'; @endphp
<div class="head">
    <div>
        <h1>{{ $merchant->business_name }} <x-badge :status="$merchant->status" /></h1>
        <p class="mono">{{ $merchant->merchant_code }}</p>
    </div>
    <a class="btn ghost" href="{{ route($role.'.merchants.index') }}">Back to merchants</a>
</div>

<div class="stats">
    <div class="stat"><span>Lifetime volume</span><b>৳{{ number_format($totals['volume'], 2) }}</b></div>
    <div class="stat"><span>MDR earned</span><b>৳{{ number_format($totals['mdr'], 2) }}</b></div>
    <div class="stat"><span>Unsettled (net)</span><b>৳{{ number_format($totals['unsettled'], 2) }}</b></div>
</div>

<div class="grid g2">
    <div class="card">
        <h2>Business</h2>
        <dl class="kv">
            <dt>Owner</dt><dd>{{ $merchant->user->name }} · {{ $merchant->user->email }}</dd>
            <dt>Phone</dt><dd>{{ $merchant->phone }}</dd>
            <dt>Category</dt><dd>{{ $merchant->business_type }} (MCC {{ $merchant->mcc }})</dd>
            <dt>Trade licence</dt><dd>{{ $merchant->trade_license_no ?: '—' }}</dd>
            <dt>Owner NID</dt><dd>{{ $merchant->nid_no ?: '—' }}</dd>
            <dt>Address</dt><dd>{{ $merchant->address ?: '—' }}, {{ $merchant->city }}</dd>
        </dl>
    </div>
    <div class="card">
        <h2>Settlement account</h2>
        <dl class="kv">
            <dt>Bank</dt><dd>{{ $merchant->bank_name ?: '—' }} {{ $merchant->bank_branch ? '· '.$merchant->bank_branch : '' }}</dd>
            <dt>Account name</dt><dd>{{ $merchant->bank_account_name ?: '—' }}</dd>
            <dt>Account no.</dt><dd class="mono">{{ $merchant->bank_account_no ?: '—' }}</dd>
            <dt>MDR</dt><dd>{{ rtrim(rtrim(number_format($merchant->mdr_percent, 2), '0'), '.') }}%</dd>
            @if ($merchant->reviewed_at)
                <dt>Last review</dt><dd>{{ $merchant->reviewer?->name }} · {{ $merchant->reviewed_at->format('d M Y H:i') }}@if($merchant->review_note)<div class="muted small">“{{ $merchant->review_note }}”</div>@endif</dd>
            @endif
        </dl>
        @if ($isAdmin)
            <form method="post" action="{{ route('admin.merchants.mdr', $merchant) }}" class="row" style="margin-top:14px;align-items:flex-end">
                @csrf @method('PATCH')
                <div style="width:130px"><label for="mdr">MDR %</label><input id="mdr" name="mdr_percent" type="number" step="0.01" min="0" max="10" value="{{ $merchant->mdr_percent }}"></div>
                <button class="btn ghost">Update MDR</button>
            </form>
        @endif
    </div>
</div>

@php
    $actions = collect([
        'approve' => ['Approve', $merchant->status === 'pending', false, ''],
        'reject' => ['Reject', $merchant->status === 'pending', false, 'danger'],
        'suspend' => ['Suspend', $merchant->status === 'approved', true, 'danger'],
        'reactivate' => ['Reactivate', $merchant->status === 'suspended', true, ''],
    ])->filter(fn ($a) => $a[1] && (! $a[2] || $isAdmin));
@endphp
@if ($actions->isNotEmpty())
<div class="card">
    <h2>Decision</h2>
    <form method="post" action="{{ route($role.'.merchants.review', $merchant) }}">
        @csrf
        <div class="f"><label for="note">Note <span class="muted" style="font-weight:400">(required to reject or suspend; shown to the merchant)</span></label>
            <textarea id="note" name="note" rows="2" maxlength="500">{{ old('note') }}</textarea></div>
        <div class="row">
            @foreach ($actions as $key => $a)
                <button class="btn {{ $a[3] }}" name="action" value="{{ $key }}">{{ $a[0] }}</button>
            @endforeach
        </div>
    </form>
</div>
@endif

@if ($canSimulate && $isAdmin)
<div class="card">
    <div class="card-h"><h2>Simulate a payment</h2><span class="small muted">Demo tool. Disable with BQR_ALLOW_SIMULATION=false</span></div>
    <form method="post" action="{{ route('admin.merchants.simulate', $merchant) }}" class="filters">
        @csrf
        <div><label for="s-amt">Amount (৳)</label><input id="s-amt" name="amount" type="number" step="0.01" min="1" value="500" required></div>
        <div><label for="s-ch">Channel</label><select id="s-ch" name="channel">@foreach (config('bangla_qr.channels') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
        <div><label for="s-qr">QR code</label>
            <select id="s-qr" name="qr_code_id"><option value="">Any (static, no link)</option>
                @foreach ($qrCodes->where('status', 'active') as $qr)<option value="{{ $qr->id }}">{{ $qr->label }} ({{ $qr->type }}{{ $qr->amount ? ' ৳'.number_format($qr->amount, 2) : '' }})</option>@endforeach
            </select></div>
        <div><label for="s-st">Outcome</label><select id="s-st" name="status"><option value="success">Success</option><option value="failed">Failed</option></select></div>
        <button class="btn">Post payment</button>
    </form>
</div>
@endif

<div class="card">
    <h2>Recent transactions</h2>
    @include('backoffice.partials.transactions-table', ['transactions' => $transactions->each->setRelation('merchant', $merchant)])
</div>
@endsection
