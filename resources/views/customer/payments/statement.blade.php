@extends('layouts.app')
@section('title', 'Statement')
@section('content')
<div class="head">
    <div><h1>Statement</h1><p>{{ $month->format('F Y') }} · {{ auth()->user()->name }}</p></div>
    <div class="row">
        <form method="get"><select name="month" class="btn ghost" onchange="this.form.submit()" aria-label="Month">
            @foreach ($months as $m)<option value="{{ $m->format('Y-m') }}" @selected($m->format('Y-m') === $month->format('Y-m'))>{{ $m->format('F Y') }}</option>@endforeach</select></form>
        <a class="btn ghost" href="{{ route('customer.payments.statement.csv', ['month' => $month->format('Y-m')]) }}">Download CSV</a>
        <button class="btn" onclick="window.print()">Print</button>
    </div>
</div>
<div class="card">
    <div class="stats" style="margin-bottom:12px"><div class="stat"><span>Total paid in {{ $month->format('F') }}</span><b>৳{{ number_format($total, 2) }}</b><small>{{ $rows->where('status', 'success')->count() }} successful payments</small></div></div>
    <div class="tw"><table>
        <thead><tr><th>Date</th><th>Merchant</th><th>Reference</th><th>Paid from</th><th class="num">Amount</th><th>Status</th></tr></thead>
        <tbody>@forelse ($rows as $t)
            <tr><td class="small">{{ $t->paid_at?->format('j M, H:i') }}</td><td>{{ $t->merchant->business_name }}</td><td class="mono">{{ $t->psp_ref }}</td><td>{{ $t->paymentAccount?->label ?? '—' }}</td><td class="num">৳{{ number_format($t->amount, 2) }}</td><td><x-badge :status="$t->status" /></td></tr>
        @empty<tr><td colspan="6" class="empty">No payments in {{ $month->format('F Y') }}.</td></tr>@endforelse</tbody>
    </table></div>
</div>
@endsection
