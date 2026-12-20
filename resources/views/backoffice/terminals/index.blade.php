@extends('layouts.app')
@section('title', 'Terminal requests')
@section('content')
<div class="head"><div><h1>Terminal requests</h1><p>QR stands, soundboxes and POS terminals requested by acquiring officers.</p></div></div>
<div class="row" style="margin-bottom:14px">
    <a class="btn sm {{ request('status') ? 'ghost' : '' }}" href="{{ route($role.'.terminals.index') }}">All</a>
    @foreach (\App\Models\TerminalRequest::STATUSES as $s)<a class="btn sm {{ request('status') === $s ? '' : 'ghost' }}" href="{{ route($role.'.terminals.index', ['status' => $s]) }}">{{ ucfirst($s) }} ({{ $counts[$s] ?? 0 }})</a>@endforeach
</div>
<div class="card"><div class="tw"><table>
    <thead><tr><th>Request</th><th>Merchant</th><th>Item</th><th>Requested by</th><th>Status</th><th></th></tr></thead>
    <tbody>@forelse ($requests as $r)
        <tr><td class="mono small">{{ $r->reference }}<div class="sub">{{ $r->created_at->format('j M Y') }}</div></td>
            <td>{{ $r->merchant->business_name }}<div class="sub">{{ $r->merchant->address ?: $r->merchant->city }}</div></td>
            <td>{{ $r->quantity }} × {{ $r->typeLabel() }}@if ($r->notes)<div class="sub">{{ $r->notes }}</div>@endif</td>
            <td>{{ $r->requester->name }}</td><td><x-badge :status="$r->status" />@if ($r->response_note)<div class="sub">{{ $r->response_note }}</div>@endif</td>
            <td style="min-width:260px">
                @if (! empty($flow[$r->status]))
                <form method="post" action="{{ route($role.'.terminals.update', $r) }}" class="row" style="flex-wrap:nowrap">@csrf
                    <input name="note" placeholder="Note (needed to reject)" maxlength="255" style="padding:4px 8px">
                    @foreach ($flow[$r->status] as $next)<button class="btn sm {{ $next === 'rejected' ? 'danger' : '' }}" name="status" value="{{ $next }}">{{ ucfirst($next === 'approved' ? 'Approve' : ($next === 'dispatched' ? 'Dispatch' : ($next === 'delivered' ? 'Delivered' : 'Reject'))) }}</button>@endforeach
                </form>
                @endif
            </td></tr>
    @empty<tr><td colspan="6" class="empty">No requests.</td></tr>@endforelse</tbody>
</table></div>{{ $requests->links() }}</div>
@endsection
