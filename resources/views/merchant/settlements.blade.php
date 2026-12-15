@extends('layouts.app')
@section('title', 'Settlements')
@section('content')
<div class="head"><div><h1>Settlements</h1><p>Paid to {{ $merchant->bank_name ?: 'your bank account' }} {{ $merchant->bank_account_no ? '· '.$merchant->bank_account_no : '' }}</p></div></div>
<div class="stats"><div class="stat hi"><span>Collected, not yet batched (net)</span><b>৳{{ number_format($unsettled, 2) }}</b></div></div>
<div class="card">
    <div class="tw">
    <table>
        <thead><tr><th>Reference</th><th>Period</th><th class="num">Payments</th><th class="num">Gross</th><th class="num">MDR</th><th class="num">Net payout</th><th>Status</th><th>Bank ref</th></tr></thead>
        <tbody>
        @forelse ($settlements as $s)
            <tr>
                <td class="mono">{{ $s->reference }}</td>
                <td class="small">{{ $s->period_start?->format('d M') }} – {{ $s->period_end?->format('d M Y') }}</td>
                <td class="num">{{ $s->txn_count }}</td>
                <td class="num">৳{{ number_format($s->gross_amount, 2) }}</td><td class="num">৳{{ number_format($s->mdr_amount, 2) }}</td>
                <td class="num"><b>৳{{ number_format($s->net_amount, 2) }}</b></td>
                <td><x-badge :status="$s->status" /></td>
                <td class="mono small">{{ $s->bank_reference ?: '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="8" class="empty">No settlements yet.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    {{ $settlements->links() }}
</div>
@endsection
