@extends('layouts.app')
@section('title', $settlement->reference)
@section('content')
@php
    $m = $settlement->merchant;
    $s = $settlement->status;
    $selfGenerated = (int) $settlement->generated_by === auth()->id();
@endphp
<div class="head">
    <div><h1><span class="mono">{{ $settlement->reference }}</span> <x-badge :status="$s" /></h1>
        <p>{{ $m->business_name }} · generated {{ $settlement->created_at->format('d M Y, H:i') }}@if ($settlement->generator) by {{ $settlement->generator->name }}@endif</p></div>
    <a class="btn ghost" href="{{ route($role.'.settlements.index') }}">All settlements</a>
</div>

<div class="stats">
    <div class="stat"><span>Gross ({{ $settlement->txn_count }} payments)</span><b>৳{{ number_format($settlement->gross_amount, 2) }}</b></div>
    <div class="stat"><span>MDR</span><b>−৳{{ number_format($settlement->mdr_amount, 2) }}</b></div>
    <div class="stat"><span>Refunds recovered</span><b>−৳{{ number_format($settlement->refund_amount, 2) }}</b></div>
    <div class="stat hi"><span>Net payout</span><b>৳{{ number_format($settlement->net_amount, 2) }}</b></div>
</div>

@if ($s === 'held') <div class="flash warn"><b>On hold.</b> {{ $settlement->hold_reason }}</div> @endif
@if ($m->status === 'suspended') <div class="flash bad"><b>Merchant suspended.</b> This settlement cannot be approved or paid until the suspension is resolved. Put it on hold meanwhile.</div> @endif
@if (blank($m->bank_account_no)) <div class="flash bad"><b>No bank account on file</b> for this merchant.</div> @endif

<div class="grid g2">
    <div class="card">
        <h2>Pay to</h2>
        <dl class="kv">
            <dt>Account name</dt><dd>{{ $m->bank_account_name ?: '—' }}</dd>
            <dt>Account no.</dt><dd class="mono">{{ $m->bank_account_no ?: '—' }}</dd>
            <dt>Bank</dt><dd>{{ $m->bank_name ?: '—' }}{{ $m->bank_branch ? ' · '.$m->bank_branch : '' }}</dd>
            <dt>Merchant</dt><dd><a href="{{ route($role.'.merchants.show', $m) }}">{{ $m->business_name }}</a> <span class="mono small">{{ $m->merchant_code }}</span></dd>
            @if ($settlement->approver)<dt>Approved</dt><dd>{{ $settlement->approver->name }} · {{ $settlement->approved_at?->format('d M Y, H:i') }}</dd>@endif
            @if ($s === 'paid')<dt>Paid</dt><dd>{{ $settlement->processor?->name }} · {{ $settlement->paid_at?->format('d M Y, H:i') }} · <span class="mono">{{ $settlement->bank_reference }}</span></dd>@endif
        </dl>
    </div>

    @if ($s !== 'paid')
    <div class="card">
        <h2>Action</h2>
        @if ($s === 'pending')
            @if ($selfGenerated) <p class="small muted">You generated this batch, so someone else has to approve it.</p>
            @else <form method="post" action="{{ route($role.'.settlements.approve', $settlement) }}" style="margin-bottom:12px">@csrf <button class="btn">Approve for payout</button></form> @endif
        @elseif ($s === 'approved')
            <form method="post" action="{{ route($role.'.settlements.pay', $settlement) }}" class="f">@csrf
                <label for="bank_reference">Bank / EFT reference</label>
                <div class="row"><input id="bank_reference" name="bank_reference" required style="max-width:260px"><button class="btn">Mark as paid</button></div>
                <div class="hint">Record this only after the transfer has gone out. Approved batches are also in the payout file.</div>
            </form>
        @elseif ($s === 'held')
            <form method="post" action="{{ route($role.'.settlements.release', $settlement) }}" style="margin-bottom:12px">@csrf <button class="btn">Release hold</button></form>
            <p class="small muted">After release it needs approval again.</p>
        @endif

        @if (in_array($s, ['pending', 'approved']))
            <form method="post" action="{{ route($role.'.settlements.hold', $settlement) }}" class="f" style="margin-top:12px">@csrf
                <label for="hold_reason">Hold this settlement</label>
                <div class="row"><input id="hold_reason" name="hold_reason" placeholder="Reason (required)" required maxlength="255" style="flex:1"><button class="btn danger">Hold</button></div>
            </form>
        @endif
    </div>
    @endif
</div>

@if ($refunds->isNotEmpty())
<div class="card">
    <h2>Refunds recovered in this batch</h2>
    <div class="tw"><table>
        <thead><tr><th>Refund</th><th>Original payment</th><th>Status</th><th class="num">Refunded to payer</th><th class="num">MDR returned</th><th class="num">Recovered</th></tr></thead>
        <tbody>@foreach ($refunds as $r)
            <tr><td class="mono"><a href="{{ route($role.'.refunds.show', $r) }}">{{ $r->reference }}</a></td><td class="mono">{{ $r->transaction->psp_ref }}</td><td><x-badge :status="$r->status" /></td>
                <td class="num">৳{{ number_format($r->amount, 2) }}</td><td class="num">৳{{ number_format($r->mdr_returned, 2) }}</td><td class="num"><b>৳{{ number_format($r->merchant_debit, 2) }}</b></td></tr>
        @endforeach</tbody>
    </table></div>
</div>
@endif

<div class="card">
    <h2>Payments in this batch</h2>
    <div class="tw"><table>
        <thead><tr><th>Paid at</th><th>Reference</th><th>Channel</th><th class="num">Amount</th><th class="num">MDR</th><th class="num">Net</th></tr></thead>
        <tbody>@foreach ($transactions as $t)
            <tr><td class="small">{{ $t->paid_at?->format('d M, H:i') }}</td><td class="mono">{{ $t->psp_ref }}</td><td>{{ config('bangla_qr.channels')[$t->channel] ?? $t->channel }}</td>
                <td class="num">৳{{ number_format($t->amount, 2) }}</td><td class="num">৳{{ number_format($t->mdr_amount, 2) }}</td><td class="num">৳{{ number_format($t->net_amount, 2) }}</td></tr>
        @endforeach</tbody>
    </table></div>
    @if ($settlement->txn_count > $transactions->count()) <p class="small muted">Showing the latest {{ $transactions->count() }} of {{ $settlement->txn_count }} payments.</p> @endif
</div>
@endsection
