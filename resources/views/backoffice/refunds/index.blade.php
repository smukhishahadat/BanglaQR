@extends('layouts.app')
@section('title', 'Refunds')
@section('content')
@php $finance = in_array($role, ['admin', 'accounts']); @endphp
<div class="head">
    <div><h1>Refunds</h1><p>Refunds are decided by accounts, paid back to the payer, then recovered from the merchant's next settlement.</p></div>
    <a class="btn" href="{{ route($role.'.refunds.create') }}">Raise a refund</a>
</div>

<div class="row" style="margin-bottom:14px">
    @foreach ([null => 'All', 'requested' => 'Requested', 'approved' => 'Approved', 'refunded' => 'Refunded', 'rejected' => 'Rejected'] as $key => $label)
        <a class="btn sm {{ ($status ?? null) == $key ? '' : 'ghost' }}" href="{{ route($role.'.refunds.index', array_filter(['status' => $key, 'q' => request('q')])) }}">{{ $label }} @if ($key) ({{ $counts[$key] ?? 0 }}) @endif</a>
    @endforeach
</div>

<div class="card">
    <form class="filters" method="get">
        @if ($status) <input type="hidden" name="status" value="{{ $status }}"> @endif
        <div class="q"><label for="q">Search</label><input id="q" name="q" value="{{ request('q') }}" placeholder="Refund or payment reference, merchant"></div>
        <button class="btn">Search</button>
    </form>
    <div class="tw"><table>
        <thead><tr><th>Refund</th><th>Merchant</th><th>Payment</th><th class="num">Refund</th><th>Reason</th><th>Status</th><th>Raised</th>@if ($finance) <th></th> @endif</tr></thead>
        <tbody>
        @forelse ($refunds as $r)
            <tr>
                <td class="mono">@if ($finance)<a href="{{ route($role.'.refunds.show', $r) }}">{{ $r->reference }}</a>@else{{ $r->reference }}@endif</td>
                <td>{{ $r->merchant->business_name }}</td>
                <td class="mono small">{{ $r->transaction->psp_ref }}<div class="muted">of ৳{{ number_format($r->transaction->amount, 2) }}</div></td>
                <td class="num"><b>৳{{ number_format($r->amount, 2) }}</b></td>
                <td class="small" style="max-width:240px">{{ \Illuminate\Support\Str::limit($r->reason, 70) }}</td>
                <td><x-badge :status="$r->status" /></td>
                <td class="small">{{ $r->created_at->diffForHumans() }}<div class="muted">{{ $r->requested_via === 'merchant' ? 'by merchant' : 'by '.($r->requester?->name ?? 'staff') }}</div></td>
                @if ($finance)<td class="right"><a class="btn ghost sm" href="{{ route($role.'.refunds.show', $r) }}">{{ $r->status === 'requested' ? 'Decide' : ($r->status === 'approved' ? 'Complete' : 'View') }}</a></td>@endif
            </tr>
        @empty
            <tr><td colspan="8" class="empty">No refunds yet.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $refunds->links() }}
</div>
@endsection
