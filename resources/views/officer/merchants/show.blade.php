@extends('layouts.app')
@section('title', $merchant->applicationNo())
@section('content')
@php [$have, $need] = $merchant->docsProgress(); $ready = $stage === 'ready' && ! $missing; @endphp
<div class="head">
    <div><h1>{{ $merchant->business_name }} @include('officer.partials.stage')</h1>
        <p><span class="mono">{{ $merchant->applicationNo() }}</span> · KYC {{ strtolower($merchant->kycLabel()) }} · lodged {{ $merchant->created_at->format('j M Y') }}</p></div>
    <div class="row">
        <a class="btn ghost" href="{{ route('officer.onboarding.index') }}">My merchants</a>
        @if ($merchant->isMakerEditable())
            <a class="btn ghost" href="{{ route('officer.onboarding.edit', $merchant) }}">Edit details</a>
            <form method="post" action="{{ route('officer.onboarding.submit', $merchant) }}">@csrf<button class="btn" @disabled(! $ready)>{{ $merchant->status === 'returned' ? 'Resubmit to manager' : 'Submit to manager' }}</button></form>
        @endif
        @if ($merchant->status === 'rejected')
            <form method="post" action="{{ route('officer.applications.reopen', $merchant) }}">@csrf<button class="btn ghost">Reopen</button></form>
        @endif
    </div>
</div>

@if ($merchant->status === 'returned') <div class="flash back"><b>Sent back by the onboarding manager.</b> {{ $merchant->review_note }}</div>
@elseif ($merchant->status === 'rejected') <div class="flash bad"><b>Rejected.</b> {{ $merchant->review_note }}</div>
@elseif ($merchant->status === 'pending') <div class="flash warn"><b>With the onboarding manager.</b> You can keep recording documents and field checks while they review it.</div>
@elseif ($merchant->isApproved()) <div class="flash"><b>Approved.</b> {{ $stage === 'qr_issued' ? 'A QR has been issued.' : 'Issue a QR and deliver the stand.' }}</div> @endif
@if ($merchant->hasPlaceholderEmail()) <div class="flash warn">This quick application has no login yet. Use <b>Edit details</b> to add the owner's real email and a password before submitting.</div> @endif
@if ($merchant->isMakerEditable() && ! $ready)
    <div class="flash warn"><b>Before you can submit:</b>
        @if ($missing) fill in {{ implode(', ', $missing) }}. @endif
        @if ($have < $need) Collect all {{ $need }} documents. @endif
        @if (! $merchant->field_verified_at) Record the field verification. @endif</div>
@endif

<div class="grid g2">
    <div class="card"><h2>Application</h2>
        <dl class="kv">
            <dt>Owner</dt><dd>{{ $merchant->user->name }} · {{ $merchant->hasPlaceholderEmail() ? 'no email yet' : $merchant->user->email }}</dd>
            <dt>Phone</dt><dd>{{ $merchant->phone ?: '—' }}</dd>
            <dt>Category</dt><dd>{{ $merchant->business_type }} (MCC {{ $merchant->mcc }})</dd>
            <dt>Trade licence</dt><dd>{{ $merchant->trade_license_no ?: '—' }}</dd>
            <dt>Owner NID</dt><dd>{{ $merchant->nid_no ?: '—' }}</dd>
            <dt>Address</dt><dd>{{ $merchant->address ?: '—' }}, {{ $merchant->city }}</dd>
            <dt>Bank</dt><dd>{{ $merchant->bank_name ?: '—' }} · {{ $merchant->bank_account_no ?: '—' }}</dd>
            <dt>Proposed MDR</dt><dd>{{ rtrim(rtrim(number_format($merchant->proposed_mdr ?? $merchant->mdr_percent, 2), '0'), '.') }}%</dd>
        </dl>
    </div>

    <div class="card"><h2>Documents <span class="muted small">({{ $have }} of {{ $need }})</span></h2>
        <form method="post" action="{{ route('officer.applications.documents', $merchant) }}">@csrf
            @foreach ($documents as $key => $label)
                <label class="opt"><input type="checkbox" name="docs[]" value="{{ $key }}" @checked(! empty($merchant->docs_received[$key])) @disabled($locked)> Collected: {{ $label }}</label>
            @endforeach
            @unless ($locked)<button class="btn" style="margin-top:6px">Save documents</button>@endunless
        </form>
        <p class="hint" style="margin-bottom:0">You record what you have collected. The onboarding manager does the final KYC verification.</p>
    </div>

    <div class="card"><h2>Field verification</h2>
        @if ($merchant->field_verified_at)
            <p class="flash" style="margin:0 0 12px"><b>Verified</b> {{ $merchant->field_verified_at->format('j M Y') }}. {{ $merchant->field_note }}</p>
        @elseif ($merchant->field_note)
            <p class="flash warn" style="margin:0 0 12px"><b>Issues found.</b> {{ $merchant->field_note }}</p>
        @else
            <p class="muted" style="margin-top:0">Not visited yet.</p>
        @endif
        @unless ($locked)
        <form method="post" action="{{ route('officer.applications.field', $merchant) }}">@csrf
            <div class="f"><label for="result">Result of your visit</label><select id="result" name="result"><option value="verified">Premises verified</option><option value="issues">Issues found</option></select></div>
            <div class="f"><label for="note">What you saw</label><textarea id="note" name="note" rows="2" maxlength="500" required></textarea></div>
            <div class="row"><button class="btn">Record result</button><a class="btn ghost" href="{{ route('officer.visits.index', ['merchant' => $merchant->id]) }}">Schedule a visit</a></div>
        </form>
        @endunless
    </div>

    <div class="card"><h2>Visits and QR</h2>
        @forelse ($merchant->visits as $v)
            <div class="row" style="padding:6px 0;border-bottom:1px solid #EDF2EF"><span>{{ $v->purposeLabel() }}</span><span class="small muted">{{ $v->scheduled_at->format('j M, H:i') }}</span><span class="spacer"></span><x-badge :status="$v->status === 'scheduled' ? 'pending' : ($v->status === 'done' ? 'success' : 'disabled')" /></div>
        @empty <p class="muted" style="margin-top:0">No visits yet.</p> @endforelse
        @if ($merchant->isApproved())
            <h3 style="margin:16px 0 6px">QR codes</h3>
            @forelse ($merchant->qrCodes as $qr)
                <div class="row" style="padding:6px 0"><a class="mono" href="{{ route('officer.qr.show', $qr) }}">{{ $qr->displayId() }}</a><span class="small muted">{{ $qr->delivered_at ? 'stand delivered' : 'stand not delivered' }}</span></div>
            @empty
                <form method="post" action="{{ route('officer.qr.issue', $merchant) }}">@csrf<button class="btn">Issue QR</button></form>
            @endforelse
        @endif
    </div>
</div>

<div class="card"><h2>Timeline</h2>
    <ul class="timeline">
        @forelse ($merchant->events as $e)
            <li class="{{ $e->type }}"><b>{{ ucfirst(str_replace('_', ' ', $e->type)) }}</b> <span class="small muted">· {{ $e->user?->name ?? 'System' }} · {{ $e->created_at->format('d M, H:i') }}</span>@if ($e->note)<div class="small">{{ $e->note }}</div>@endif</li>
        @empty <li class="small muted">No activity yet.</li> @endforelse
    </ul>
</div>
@endsection
