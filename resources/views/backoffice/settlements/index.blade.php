@extends('layouts.app')
@section('title', 'Settlements')
@section('content')
@php $finance = in_array($role, ['admin', 'accounts']); @endphp
<div class="head">
    <div><h1>Settlements</h1><p>Batches of successful payments, net of MDR and refunds. Accounts approves, then pays.</p></div>
    @if ($finance) <a class="btn ghost" href="{{ route($role.'.settlements.export') }}">Download payout file</a> @endif
</div>

<p class="steps"><span class="on">1 Risk officer generates</span> › <b>2 Accounts approves</b> › <b>3 Accounts pays</b> · a batch can be held at any point before payment</p>

@if (in_array($role, ['admin', 'risk']))
<div class="card">
    <h2>Generate settlement batches</h2>
    <form method="post" action="{{ route($role.'.settlements.generate') }}" class="filters">
        @csrf
        <div><label for="until">Settle transactions up to</label><input id="until" type="date" name="until" max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}" required></div>
        <div class="q"><label for="merchant_id">Merchant</label>
            <select id="merchant_id" name="merchant_id"><option value="">All approved merchants</option>
                @foreach ($merchants as $m)<option value="{{ $m->id }}">{{ $m->business_name }} ({{ $m->merchant_code }})</option>@endforeach</select></div>
        <button class="btn">Generate</button>
    </form>
</div>
@endif

<div class="row" style="margin-bottom:14px">
    @foreach ([null => 'All', 'pending' => 'Awaiting approval', 'approved' => 'Approved', 'held' => 'On hold', 'paid' => 'Paid'] as $key => $label)
        <a class="btn sm {{ ($status ?? null) == $key ? '' : 'ghost' }}" href="{{ route($role.'.settlements.index', array_filter(['status' => $key])) }}">{{ $label }}</a>
    @endforeach
</div>

<div class="card">
    <div class="tw">
    <table>
        <thead><tr><th>Reference</th><th>Merchant</th><th>Period</th><th class="num">Txns</th><th class="num">Gross</th><th class="num">MDR</th><th class="num">Refunds</th><th class="num">Net payout</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse ($settlements as $s)
            <tr>
                <td class="mono">@if ($finance)<a href="{{ route($role.'.settlements.show', $s) }}">{{ $s->reference }}</a>@else{{ $s->reference }}@endif</td>
                <td><a href="{{ route($role.'.merchants.show', $s->merchant_id) }}">{{ $s->merchant->business_name }}</a>
                    <div class="small muted">{{ $s->merchant->bank_name }} {{ $s->merchant->bank_account_no ? '· '.$s->merchant->bank_account_no : '' }}</div></td>
                <td class="small">{{ $s->period_start?->format('d M') }} – {{ $s->period_end?->format('d M Y') }}</td>
                <td class="num">{{ $s->txn_count }}</td>
                <td class="num">৳{{ number_format($s->gross_amount, 2) }}</td>
                <td class="num">৳{{ number_format($s->mdr_amount, 2) }}</td>
                <td class="num">{{ $s->refund_amount > 0 ? '−৳'.number_format($s->refund_amount, 2) : '—' }}</td>
                <td class="num"><b>৳{{ number_format($s->net_amount, 2) }}</b></td>
                <td><x-badge :status="$s->status" />@if ($s->status === 'held')<div class="small muted">{{ $s->hold_reason }}</div>@endif</td>
                <td class="right">
                    @if ($finance && $s->status !== 'paid')
                        <a class="btn ghost sm" href="{{ route($role.'.settlements.show', $s) }}">{{ $s->status === 'approved' ? 'Pay' : 'Review' }}</a>
                    @elseif ($s->status === 'paid')
                        <span class="small muted mono">{{ $s->bank_reference }}</span><div class="small muted">{{ $s->paid_at?->format('d M Y') }}</div>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="10" class="empty">No settlements yet.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    {{ $settlements->links() }}
</div>
@endsection
