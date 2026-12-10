@extends('layouts.app')
@section('title', $merchant->business_name)
@section('content')
<div class="head">
    <div>
        <h1>{{ $merchant->business_name }} <x-badge :status="$merchant->status" /> @if ($merchant->isOverdue()) <span class="tag">Past SLA</span> @endif</h1>
        <p>Submitted {{ $merchant->clockStart()->format('d M Y, H:i') }} ({{ $merchant->clockStart()->diffForHumans() }}) · <span class="mono">{{ $merchant->merchant_code }}</span>@if ($merchant->onboarder) · onboarded by {{ $merchant->onboarder->name }} through the dashboard @endif</p>
    </div>
    <a class="btn ghost" href="{{ route('manager.applications.index') }}">Back to queue</a>
</div>

<div class="grid g2">
    <div>
        <div class="card">
            <h2>Applicant</h2>
            <dl class="kv">
                <dt>Owner</dt><dd>{{ $merchant->user->name }} · {{ $merchant->user->email }}</dd>
                <dt>Phone</dt><dd>{{ $merchant->phone }}</dd>
                <dt>Category</dt><dd>{{ $merchant->business_type }} (MCC {{ $merchant->mcc }})</dd>
                <dt>Trade licence</dt><dd>{{ $merchant->trade_license_no ?: '—' }}</dd>
                <dt>Owner NID</dt><dd>{{ $merchant->nid_no ?: '—' }}</dd>
                <dt>Address</dt><dd>{{ $merchant->address ?: '—' }}, {{ $merchant->city }}</dd>
                <dt>Bank</dt><dd>{{ $merchant->bank_name ?: '—' }}{{ $merchant->bank_branch ? ' · '.$merchant->bank_branch : '' }}</dd>
                <dt>Account</dt><dd>{{ $merchant->bank_account_name ?: '—' }} · <span class="mono">{{ $merchant->bank_account_no ?: '—' }}</span></dd>
            </dl>
        </div>

        <div class="card">
            <div class="card-h"><h2>KYC checklist</h2><span class="small muted">{{ $merchant->kycPassed() }} of {{ $merchant->kycTotal() }}</span></div>
            <form method="post" action="{{ route('manager.applications.kyc', $merchant) }}">
                @csrf
                @foreach ($kyc as $key => $label)
                    <label class="check"><input type="checkbox" name="checks[]" value="{{ $key }}" @checked(! empty($checks[$key])) @disabled(! $merchant->isOpen())> {{ $label }}</label>
                @endforeach
                @if ($merchant->isOpen()) <button class="btn ghost sm">Save checklist</button> @endif
            </form>
        </div>
    </div>

    <div>
        <div class="card">
            <h2>Reviewer</h2>
            <form method="post" action="{{ route('manager.applications.assign-one', $merchant) }}" class="row" style="flex-wrap:nowrap">
                @csrf
                <select name="staff_id" aria-label="Reviewer" @disabled(! $merchant->isOpen())><option value="">Unassigned</option>
                    @foreach ($staff as $u)<option value="{{ $u->id }}" @selected($merchant->assigned_to === $u->id)>{{ $u->name }}</option>@endforeach</select>
                @if ($merchant->isOpen()) <button class="btn ghost">Assign</button> @endif
            </form>
            @if ($merchant->assigned_at) <div class="hint">Assigned {{ $merchant->assigned_at->diffForHumans() }}</div> @endif
        </div>

        @if ($merchant->status === 'returned')
        <div class="card"><h2>Decision</h2>
            <div class="flash back" style="margin:0"><b>Sent back to {{ $merchant->onboarder?->name ?? 'the maker' }}.</b> “{{ $merchant->review_note }}”
                <div class="small" style="margin-top:4px">It returns to your queue when they resubmit it.</div></div></div>
        @elseif ($merchant->isOpen())
        <div class="card">
            <h2>Decision</h2>
            <form method="post" action="{{ route('manager.applications.decide', $merchant) }}">
                @csrf
                <div class="f" style="max-width:220px"><label for="mdr">MDR to grant (%)</label>
                    <input id="mdr" name="mdr_percent" type="number" step="0.01" min="{{ $mdrMin }}" max="{{ $mdrMax }}" value="{{ old('mdr_percent', $merchant->proposed_mdr ?? $merchant->mdr_percent) }}">
                    <div class="hint">Between {{ $mdrMin }}% and {{ $mdrMax }}%. Used on approval.@if ($merchant->proposed_mdr) The maker proposed {{ $merchant->proposed_mdr }}%.@endif</div></div>
                <div class="f"><label for="note">Message / reason</label>
                    <textarea id="note" name="note" rows="3" maxlength="500">{{ old('note') }}</textarea>
                    <div class="hint">Required to reject, send back or request information. {{ $merchant->isDashboardOnboarded() ? 'The maker sees it.' : 'The merchant sees it.' }}</div></div>
                <div class="row">
                    <button class="btn" name="action" value="approve" @disabled(! $merchant->kycComplete())>Approve</button>
                    @if ($merchant->isDashboardOnboarded())
                        <button class="btn ghost" name="action" value="return">Send back to maker</button>
                    @else
                        <button class="btn ghost" name="action" value="request_info">Request information</button>
                    @endif
                    <button class="btn danger" name="action" value="reject">Reject</button>
                </div>
                @unless ($merchant->kycComplete()) <div class="hint" style="margin-top:8px">Approval unlocks when all KYC checks are saved as verified.</div> @endunless
            </form>
        </div>
        @elseif ($merchant->reviewed_at)
        <div class="card"><h2>Decision</h2>
            <p style="margin:0">{{ ucfirst($merchant->status) }} by {{ $merchant->reviewer?->name ?? 'system' }} on {{ $merchant->reviewed_at->format('d M Y H:i') }}@if($merchant->review_note): “{{ $merchant->review_note }}”@endif</p></div>
        @endif

        <div class="card">
            <h2>Timeline</h2>
            <form method="post" action="{{ route('manager.applications.note', $merchant) }}" class="row" style="margin-bottom:16px;flex-wrap:nowrap">
                @csrf <input name="note" placeholder="Add an internal note" maxlength="500" required aria-label="Internal note"><button class="btn ghost">Add</button>
            </form>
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
</div>
@endsection
