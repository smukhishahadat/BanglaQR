@extends('layouts.app')
@section('title', 'Disputes')
@section('content')
<div class="head"><div><h1>Disputes</h1><p>Problems customers have reported with a payment. Upholding one sends a refund to accounts.</p></div></div>
<div class="row" style="margin-bottom:14px">
    @foreach ([null => 'All', 'active' => 'Needs work', 'open' => 'New', 'under_review' => 'Under review', 'resolved' => 'Resolved', 'rejected' => 'Rejected'] as $key => $label)
        <a class="btn sm {{ ($status ?? null) == $key ? '' : 'ghost' }}" href="{{ route($role.'.disputes.index', array_filter(['status' => $key, 'q' => request('q')])) }}">{{ $label }}@if ($key && $key !== 'active') ({{ $counts[$key] ?? 0 }})@endif</a>
    @endforeach
</div>
<div class="card">
    <form class="filters" method="get">
        @if ($status ?? null) <input type="hidden" name="status" value="{{ $status }}"> @endif
        <div class="q"><label for="q">Search</label><input id="q" name="q" value="{{ request('q') }}" placeholder="Dispute, payment reference, merchant, customer"></div>
        <button class="btn">Search</button>
    </form>
    <div class="tw"><table>
        <thead><tr><th>Dispute</th><th>Customer</th><th>Merchant</th><th>Payment</th><th>Reason</th><th>Status</th><th>Raised</th></tr></thead>
        <tbody>@forelse ($disputes as $d)
            <tr><td class="mono"><a href="{{ route($role.'.disputes.show', $d) }}">{{ $d->reference }}</a></td><td>{{ $d->customer->name }}</td><td>{{ $d->merchant->business_name }}</td>
                <td class="small mono">{{ $d->transaction->psp_ref }}<div class="sub">৳{{ number_format($d->transaction->amount, 2) }}</div></td><td class="small">{{ $d->reasonLabel() }}</td>
                <td><x-badge :status="$d->status === 'under_review' ? 'pending' : ($d->status === 'open' ? 'requested' : $d->status)" /><div class="sub">{{ ucfirst(str_replace('_', ' ', $d->status)) }}</div></td>
                <td class="small">{{ $d->created_at->diffForHumans() }}</td></tr>
        @empty<tr><td colspan="7" class="empty">No disputes.</td></tr>@endforelse</tbody>
    </table></div>
    {{ $disputes->links() }}
</div>
@endsection
