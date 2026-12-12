@extends('layouts.app')
@section('title', 'Refunds')
@section('content')
<div class="head"><div><h1>Refunds</h1><p>Request a refund from the payment in your transactions. Approved refunds are deducted from your next settlement.</p></div>
    <a class="btn ghost" href="{{ route('customer.transactions.index', ['status' => 'success']) }}">Find a payment</a></div>
<div class="card">
    <div class="tw"><table>
        <thead><tr><th>Refund</th><th>Payment</th><th class="num">Amount</th><th>Reason</th><th>Status</th><th>Requested</th><th>Note</th></tr></thead>
        <tbody>
        @forelse ($refunds as $r)
            <tr>
                <td class="mono">{{ $r->reference }}</td>
                <td class="mono small">{{ $r->transaction->psp_ref }}</td>
                <td class="num">৳{{ number_format($r->amount, 2) }}<div class="small muted">you bear ৳{{ number_format($r->merchant_debit, 2) }}</div></td>
                <td class="small" style="max-width:220px">{{ \Illuminate\Support\Str::limit($r->reason, 70) }}</td>
                <td><x-badge :status="$r->status" /></td>
                <td class="small">{{ $r->created_at->format('d M Y') }}</td>
                <td class="small" style="max-width:220px">{{ $r->decision_note ?: '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">No refunds yet.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $refunds->links() }}
</div>
@endsection
