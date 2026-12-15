@extends('layouts.app')
@section('title', 'Disputes')
@section('content')
<div class="head"><div><h1>Disputes</h1><p>Problems you have reported with a payment. Raise one from a payment receipt.</p></div>
    <a class="btn ghost" href="{{ route('customer.payments.index') }}">Find a payment</a></div>
<div class="card">
    <div class="tw"><table>
        <thead><tr><th>Dispute</th><th>Merchant</th><th>Payment</th><th>Reason</th><th>Status</th><th>Raised</th></tr></thead>
        <tbody>@forelse ($disputes as $d)
            <tr><td class="mono"><a href="{{ route('customer.disputes.show', $d) }}">{{ $d->reference }}</a></td><td>{{ $d->merchant->business_name }}</td>
                <td class="small">{{ $d->transaction->psp_ref }}<div class="sub">৳{{ number_format($d->transaction->amount, 2) }}</div></td><td class="small">{{ $d->reasonLabel() }}</td>
                <td><x-badge :status="$d->status === 'under_review' ? 'pending' : ($d->status === 'open' ? 'requested' : $d->status)" /><div class="sub">{{ ucfirst(str_replace('_', ' ', $d->status)) }}</div></td>
                <td class="small">{{ $d->created_at->format('j M Y') }}</td></tr>
        @empty<tr><td colspan="6" class="empty">No disputes. If a payment looks wrong, open it in Payment History and choose <b>Report a problem</b>.</td></tr>@endforelse</tbody>
    </table></div>
    {{ $disputes->links() }}
</div>
@endsection
