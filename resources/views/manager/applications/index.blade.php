@extends('layouts.app')
@section('title', 'Applications')
@section('content')
<div class="head"><div><h1>Applications</h1><p>Oldest first. Select rows to assign them to a reviewer.</p></div></div>

<div class="row" style="margin-bottom:14px">
    @php
        $open = ($counts['pending'] ?? 0) + ($counts['info_requested'] ?? 0) + ($counts['returned'] ?? 0);
        $tabs = ['open' => ['Open', $open], 'pending' => ['New', $counts['pending'] ?? 0], 'info_requested' => ['Info requested', $counts['info_requested'] ?? 0], 'returned' => ['Returned to maker', $counts['returned'] ?? 0], 'approved' => ['Approved', $counts['approved'] ?? 0], 'rejected' => ['Rejected', $counts['rejected'] ?? 0], 'all' => ['All', $counts->sum()]];
    @endphp
    @foreach ($tabs as $key => [$label, $n])
        <a class="btn sm {{ $status === $key ? '' : 'ghost' }}" href="{{ route('manager.applications.index', array_filter(['status' => $key, 'assigned' => $assigned, 'q' => request('q')])) }}">{{ $label }} ({{ $n }})</a>
    @endforeach
</div>

<div class="card">
    <form class="filters" method="get">
        <input type="hidden" name="status" value="{{ $status }}">
        <div><label for="assigned">Reviewer</label>
            <select id="assigned" name="assigned"><option value="">Anyone</option><option value="unassigned" @selected($assigned === 'unassigned')>Unassigned</option>
                @foreach ($staff as $u)<option value="{{ $u->id }}" @selected((string) $assigned === (string) $u->id)>{{ $u->name }}</option>@endforeach</select></div>
        <div class="q"><label for="q">Search</label><input id="q" name="q" value="{{ request('q') }}" placeholder="Name, code, phone, licence"></div>
        <button class="btn">Filter</button>
    </form>

    <form method="post" action="{{ route('manager.applications.assign') }}">
        @csrf
        <div class="row no-print" style="margin-bottom:12px">
            <select name="staff_id" style="width:auto;min-width:200px" aria-label="Assign to"><option value="">Unassign</option>@foreach ($staff as $u)<option value="{{ $u->id }}">Assign to {{ $u->name }}</option>@endforeach</select>
            <button class="btn ghost sm">Apply to selected</button>
        </div>
        <div class="tw"><table>
            <thead><tr><th><input type="checkbox" aria-label="Select all" onclick="document.querySelectorAll('.pick').forEach(c=>c.checked=this.checked)" style="width:auto"></th>
                <th>Merchant</th><th>Category</th><th>Waiting</th><th>KYC</th><th>Reviewer</th><th>Status</th></tr></thead>
            <tbody>
            @forelse ($merchants as $m)
                <tr>
                    <td>@if ($m->isOpen())<input class="pick" type="checkbox" name="ids[]" value="{{ $m->id }}" aria-label="Select {{ $m->business_name }}" style="width:auto">@endif</td>
                    <td><a href="{{ route('manager.applications.show', $m) }}"><b>{{ $m->business_name }}</b></a><div class="small muted">{{ $m->user->name }} · {{ $m->city }}@if ($m->onboarder) · via dashboard ({{ $m->onboarder->name }})@endif</div></td>
                    <td>{{ $m->business_type }}</td>
                    <td class="small">{{ ($m->submitted_at ?? $m->created_at)->diffForHumans(null, true) }} @if ($m->isOverdue()) <span class="tag">Past SLA</span> @endif</td>
                    <td><span class="meter" title="{{ $m->kycPassed() }} of {{ $m->kycTotal() }} checks">@for ($i = 0; $i < $m->kycTotal(); $i++)<i class="{{ $i < $m->kycPassed() ? 'on' : '' }}"></i>@endfor</span></td>
                    <td>{{ $m->assignee?->name ?? '—' }}</td>
                    <td><x-badge :status="$m->status" /></td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty">No applications here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </form>
    {{ $merchants->links() }}
</div>
@endsection
