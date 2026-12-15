@extends('layouts.app')
@section('title', 'Audit log')
@section('content')
<div class="head"><div><h1>Audit log</h1><p>Who changed what: merchant decisions, settlements, refunds, API clients, users and sign-ins.</p></div></div>
<div class="card">
    <form class="filters" method="get">
        <div class="q"><label for="q">Search</label><input id="q" name="q" value="{{ request('q') }}" placeholder="Person, merchant, reference"></div>
        <div><label for="area">Area</label><select id="area" name="area"><option value="">Everything</option>@foreach ($areas as $k => $label)<option value="{{ $k }}" @selected($area === $k)>{{ $label }}</option>@endforeach</select></div>
        <div><label for="from">From</label><input id="from" type="date" name="from" value="{{ request('from') }}"></div>
        <div><label for="to">To</label><input id="to" type="date" name="to" value="{{ request('to') }}"></div>
        <button class="btn">Filter</button>
    </form>
    <div class="tw"><table>
        <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Details</th><th>IP</th></tr></thead>
        <tbody>
        @forelse ($logs as $l)
            <tr>
                <td class="small" style="white-space:nowrap">{{ $l->created_at?->format('d M Y, H:i') }}</td>
                <td>{{ $l->user?->name ?? 'System' }}@if ($l->user)<div class="sub">{{ ucfirst($l->user->role) }}</div>@endif</td>
                <td><span class="badge {{ str_contains($l->action, 'failed') || str_contains($l->action, 'revoked') || str_contains($l->action, 'rejected') || str_contains($l->action, 'suspended') ? 'b-failed' : '' }}">{{ $l->action }}</span></td>
                <td>{{ $l->summary }}</td>
                <td class="small mono">{{ $l->ip ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="empty">Nothing recorded for this filter.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $logs->links() }}
</div>
@endsection
