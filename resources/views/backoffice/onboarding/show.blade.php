@extends('layouts.app')
@section('title', $merchant->business_name)
@section('content')
<div class="head">
    <div>
        <h1>{{ $merchant->business_name }} <x-badge :status="$merchant->status" /></h1>
        <p><span class="mono">{{ $merchant->merchant_code }}</span> · onboarded by {{ $merchant->onboarder?->name ?? 'a former user' }}
            @if ($merchant->submitted_at) · submitted {{ $merchant->submitted_at->diffForHumans() }} @endif</p>
    </div>
    <div class="row">
        <a class="btn ghost" href="{{ route($role.'.onboarding.index') }}">All onboardings</a>
        @if ($merchant->isMakerEditable())
            <a class="btn ghost" href="{{ route($role.'.onboarding.edit', $merchant) }}">Edit</a>
            <form method="post" action="{{ route($role.'.onboarding.submit', $merchant) }}">@csrf
                <button class="btn" @disabled($missing)>{{ $merchant->status === 'returned' ? 'Resubmit to manager' : 'Submit to manager' }}</button></form>
        @endif
        @if ($merchant->status === 'draft')
            <form method="post" action="{{ route($role.'.onboarding.destroy', $merchant) }}" onsubmit="return confirm('Delete this draft and the login created for it?')">@csrf @method('DELETE')
                <button class="btn danger">Delete draft</button></form>
        @endif
    </div>
</div>

@switch ($merchant->status)
    @case ('returned')
        <div class="flash back"><b>Sent back for correction.</b> {{ $merchant->review_note }}
            <div class="small" style="margin-top:4px">Fix the details, then resubmit. The manager's KYC checks restart after resubmission.</div></div>
        @break
    @case ('pending')
        <div class="flash warn"><b>With the onboarding manager.</b> You can't edit it while it is under review. It comes back to you only if the manager sends it back.</div>
        @break
    @case ('approved')
        <div class="flash"><b>Approved</b> by {{ $merchant->reviewer?->name }}. The merchant can now sign in and issue QR codes.</div>
        @break
    @case ('rejected')
        <div class="flash bad"><b>Rejected.</b> {{ $merchant->review_note }}</div>
        @break
    @case ('draft')
        @if ($missing) <div class="flash warn"><b>Not ready to submit.</b> Still missing: {{ implode(', ', $missing) }}.</div> @endif
        @break
@endswitch

<div class="grid g2">
    <div class="card">
        <h2>Application</h2>
        <dl class="kv">
            <dt>Owner</dt><dd>{{ $merchant->user->name }} · {{ $merchant->user->email }}</dd>
            <dt>Mobile</dt><dd>{{ $merchant->phone ?: '—' }}</dd>
            <dt>Category</dt><dd>{{ $merchant->business_type }} (MCC {{ $merchant->mcc }})</dd>
            <dt>Trade licence</dt><dd>{{ $merchant->trade_license_no ?: '—' }}</dd>
            <dt>Owner NID</dt><dd>{{ $merchant->nid_no ?: '—' }}</dd>
            <dt>Address</dt><dd>{{ $merchant->address ?: '—' }}, {{ $merchant->city }}</dd>
            <dt>Bank</dt><dd>{{ $merchant->bank_name ?: '—' }}{{ $merchant->bank_branch ? ' · '.$merchant->bank_branch : '' }}</dd>
            <dt>Account</dt><dd>{{ $merchant->bank_account_name ?: '—' }} · <span class="mono">{{ $merchant->bank_account_no ?: '—' }}</span></dd>
            <dt>MDR</dt><dd>{{ rtrim(rtrim(number_format($merchant->mdr_percent, 2), '0'), '.') }}% {{ $merchant->status === 'approved' ? 'granted' : 'proposed' }}</dd>
        </dl>
    </div>
    <div class="card">
        <h2>Timeline</h2>
        <ul class="timeline">
            @forelse ($merchant->events as $e)
                <li class="{{ $e->type }}"><b>{{ ucfirst(str_replace('_', ' ', $e->type)) }}</b> <span class="small muted">· {{ $e->user?->name ?? 'System' }} · {{ $e->created_at->format('d M, H:i') }}</span>
                    @if ($e->note)<div class="small">{{ $e->note }}</div>@endif</li>
            @empty
                <li class="small muted">No activity yet.</li>
            @endforelse
        </ul>
    </div>
</div>
@endsection
