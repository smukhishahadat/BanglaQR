@extends('layouts.app')
@section('title', $refund->reference)
@section('content')
@php $own = (int) $refund->requested_by === auth()->id(); @endphp
<div class="head">
    <div><h1><span class="mono">{{ $refund->reference }}</span> <x-badge :status="$refund->status" /></h1>
        <p>{{ $refund->merchant->business_name }} · raised {{ $refund->created_at->format('d M Y, H:i') }}
           {{ $refund->requested_via === 'merchant' ? 'by the merchant' : 'by '.($refund->requester?->name ?? 'staff') }}</p></div>
    <a class="btn ghost" href="{{ route($role.'.refunds.index') }}">All refunds</a>
</div>

<div class="stats">
    <div class="stat hi"><span>Refund to payer</span><b>৳{{ number_format($refund->amount, 2) }}</b></div>
    <div class="stat"><span>MDR returned to merchant</span><b>৳{{ number_format($refund->mdr_returned, 2) }}</b></div>
    <div class="stat"><span>Recovered from merchant</span><b>৳{{ number_format($refund->merchant_debit, 2) }}</b></div>
</div>

<div class="grid g2">
    <div class="card">
        <h2>Details</h2>
        <dl class="kv">
            <dt>Reason</dt><dd>{{ $refund->reason }}</dd>
            <dt>Payment</dt><dd><span class="mono">{{ $refund->transaction->psp_ref }}</span> · ৳{{ number_format($refund->transaction->amount, 2) }} · {{ $refund->transaction->paid_at?->format('d M Y') }}</dd>
            <dt>Payer</dt><dd>{{ $refund->transaction->payer_name ?: '—' }} {{ $refund->transaction->payer_account ? '(•••'.substr($refund->transaction->payer_account, -4).')' : '' }}</dd>
            @if ($refund->decider)<dt>Decision</dt><dd>{{ $refund->decider->name }} · {{ $refund->decided_at?->format('d M Y, H:i') }}@if ($refund->decision_note)<div class="small muted">“{{ $refund->decision_note }}”</div>@endif</dd>@endif
            @if ($refund->refunded_at)<dt>Paid back</dt><dd>{{ $refund->refunder?->name }} · {{ $refund->refunded_at->format('d M Y, H:i') }} · <span class="mono">{{ $refund->psp_refund_ref }}</span></dd>@endif
            <dt>Recovery</dt><dd>@if ($refund->settlement)<a href="{{ route($role.'.settlements.show', $refund->settlement) }}">{{ $refund->settlement->reference }}</a>
                @elseif (in_array($refund->status, ['approved', 'refunded'])) Will be deducted from the next settlement @else — @endif</dd>
        </dl>
    </div>

    <div class="card">
        <h2>Action</h2>
        @if ($refund->status === 'requested')
            @if ($own)
                <p class="muted">You raised this refund, so someone else must decide it.</p>
            @else
                <form method="post" action="{{ route($role.'.refunds.decide', $refund) }}">
                    @csrf
                    <div class="f"><label for="note">Note <span class="muted" style="font-weight:400">(required to reject)</span></label><textarea id="note" name="note" rows="2" maxlength="500">{{ old('note') }}</textarea></div>
                    <div class="row"><button class="btn" name="action" value="approve">Approve</button><button class="btn danger" name="action" value="reject">Reject</button></div>
                </form>
            @endif
        @elseif ($refund->status === 'approved')
            <form method="post" action="{{ route($role.'.refunds.complete', $refund) }}">
                @csrf
                <label for="psp_refund_ref">PSP / switch refund reference</label>
                <div class="row"><input id="psp_refund_ref" name="psp_refund_ref" required maxlength="64" style="max-width:260px"><button class="btn">Mark as refunded</button></div>
                <div class="hint">Record this once the payer has been paid back. The merchant is debited at their next settlement either way.</div>
            </form>
        @else
            <p class="muted">Nothing more to do on this refund.</p>
        @endif
    </div>
</div>
@endsection
