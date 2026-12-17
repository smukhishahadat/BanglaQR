@extends('layouts.app')
@section('title', 'Transactions')
@section('content')
<div class="head"><div><h1>Transactions</h1><p>Filtered view: ৳{{ number_format($totals['amount'], 2) }} gross · ৳{{ number_format($totals['mdr'], 2) }} MDR · ৳{{ number_format($totals['net'], 2) }} net</p></div></div>
<div class="card">
    <form class="filters" method="get">
        <div><label for="status">Status</label><select id="status" name="status"><option value="">All</option>@foreach (['success', 'failed'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>@endforeach</select></div>
        <div><label for="channel">Channel</label><select id="channel" name="channel"><option value="">All</option>@foreach (config('bangla_qr.channels') as $k => $v)<option value="{{ $k }}" @selected(request('channel') === $k)>{{ $v }}</option>@endforeach</select></div>
        <div><label for="from">From</label><input id="from" type="date" name="from" value="{{ request('from') }}"></div>
        <div><label for="to">To</label><input id="to" type="date" name="to" value="{{ request('to') }}"></div>
        @if ($cashiers->isNotEmpty())<div><label for="cashier">Counter</label><select id="cashier" name="cashier"><option value="">All</option>@foreach ($cashiers as $c)<option value="{{ $c->id }}" @selected((string) request('cashier') === (string) $c->id)>{{ $c->counter }}</option>@endforeach</select></div>@endif
        <button class="btn">Filter</button>
    </form>
    <div class="tw">
    <table>
        <thead><tr><th>Paid at</th><th>Reference</th><th>Counter</th><th>Channel</th><th>Payer</th><th>Status</th><th class="num">Amount</th><th class="num">MDR</th><th class="num">Net</th><th>Settled</th><th></th></tr></thead>
        <tbody>
        @forelse ($transactions as $t)
            <tr>
                <td class="small">{{ $t->paid_at?->format('d M Y, H:i') }}</td><td class="mono">{{ $t->psp_ref }}</td><td class="small">{{ $t->cashier?->counter ?? '—' }}</td>
                <td>{{ config('bangla_qr.channels')[$t->channel] ?? $t->channel }}</td>
                <td class="small">{{ $t->payer_name ?: '—' }} {{ $t->payer_account ? '(•••'.substr($t->payer_account, -4).')' : '' }}</td>
                <td><x-badge :status="$t->status" /></td>
                <td class="num">৳{{ number_format($t->amount, 2) }}</td><td class="num">৳{{ number_format($t->mdr_amount, 2) }}</td><td class="num">৳{{ number_format($t->net_amount, 2) }}</td>
                <td class="small">{{ $t->settlement_id ? 'Yes' : ($t->status === 'success' ? 'Not yet' : '—') }}</td>
                <td class="right">
                    @if ($t->status === 'success' && $t->paid_at?->gte(now()->subDays(config('bangla_qr.refunds.window_days'))) && (float) $t->amount - (float) ($t->refunded_sum ?? 0) > 0)
                        <a class="btn ghost sm" href="{{ route('merchant.refunds.create', ['transaction' => $t->id]) }}">Refund</a>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="11" class="empty">No transactions match.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    {{ $transactions->links() }}
</div>
@endsection
