@extends('layouts.app')
@section('title', 'KYC Review')
@section('content')
<div class="head"><div><h1>KYC review</h1><p>Applications with documents or a field check still outstanding, oldest first.</p></div></div>
<div class="card">
    <div class="tw"><table>
        <thead><tr><th>Application</th><th>Merchant</th><th>Stage</th><th>Documents</th><th>Field check</th><th>Waiting</th><th></th></tr></thead>
        <tbody>
        @forelse ($merchants as $m)
            @php [$have, $need] = $m->docsProgress(); $s = $m->stage(); $old = $m->created_at->lt(now()->subDays($stale)); @endphp
            <tr>
                <td class="mono">{{ $m->applicationNo() }}</td>
                <td><a href="{{ route('officer.onboarding.show', $m) }}"><b>{{ $m->business_name }}</b></a><div class="small muted">{{ $m->firstMissingDocument() ? 'Missing: '.$m->firstMissingDocument() : 'All documents in' }}</div></td>
                <td>@include('officer.partials.stage', ['stage' => $s])</td>
                <td>{{ $have }} of {{ $need }}</td>
                <td>{{ $m->field_verified_at ? 'Verified' : ($m->field_note ? 'Issues found' : 'Not visited') }}</td>
                <td class="small" style="{{ $old ? 'color:var(--warn);font-weight:600' : '' }}">{{ $m->created_at->diffForHumans(null, true) }}</td>
                <td class="right"><a class="btn ghost sm" href="{{ route('officer.onboarding.show', $m) }}">Review</a></td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">All caught up. Nothing is waiting on documents or a field check.</td></tr>
        @endforelse
        </tbody>
    </table></div>
</div>
@endsection
