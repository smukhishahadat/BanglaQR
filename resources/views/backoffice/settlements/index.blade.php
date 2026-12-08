@extends('layouts.app')
@section('title', 'Settlements')
@section('content')
<div class="head"><div><h1>Settlements</h1><p>Batches of successful transactions, paid out net of MDR.</p></div></div>

@if (in_array($role, ['admin', 'officer']))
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
    @foreach ([null => 'All', 'pending' => 'Pending payout', 'paid' => 'Paid'] as $key => $label)
        <a class="btn sm {{ ($status ?? null) == $key ? '' : 'ghost' }}" href="{{ route($role.'.settlements.index', array_filter(['status' => $key])) }}">{{ $label }}</a>
    @endforeach
</div>

<div class="card">
    <div class="tw">
    <table>
        <thead><tr><th>Reference</th><th>Merchant</th><th>Period</th><th class="num">Txns</th><th class="num">Gross</th><th class="num">MDR</th><th class="num">Net payout</th><th>Status</th><th>Payout</th></tr></thead>
        <tbody>
        @forelse ($settlements as $s)
            <tr>
                <td class="mono">{{ $s->reference }}</td>
                <td><a href="{{ route($role.'.merchants.show', $s->merchant_id) }}">{{ $s->merchant->business_name }}</a>
                    <div class="small muted">{{ $s->merchant->bank_name }} {{ $s->merchant->bank_account_no ? '· '.$s->merchant->bank_account_no : '' }}</div></td>
                <td class="small">{{ $s->period_start?->format('d M') }} – {{ $s->period_end?->format('d M Y') }}</td>
                <td class="num">{{ $s->txn_count }}</td>
                <td class="num">৳{{ number_format($s->gross_amount, 2) }}</td>
                <td class="num">৳{{ number_format($s->mdr_amount, 2) }}</td>
                <td class="num"><b>৳{{ number_format($s->net_amount, 2) }}</b></td>
                <td><x-badge :status="$s->status" /></td>
                <td style="min-width:210px">
                    @if ($s->status === 'pending')
                        <form method="post" action="{{ route($role.'.settlements.pay', $s) }}" class="row" style="flex-wrap:nowrap">
                            @csrf
                            <input name="bank_reference" placeholder="Bank / EFT ref" required style="padding:4px 8px">
                            <button class="btn sm">Mark paid</button>
                        </form>
                    @else
                        <span class="small muted mono">{{ $s->bank_reference }}</span><div class="small muted">{{ $s->paid_at?->format('d M Y') }}</div>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="9" class="empty">No settlements yet.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    {{ $settlements->links() }}
</div>
@endsection
