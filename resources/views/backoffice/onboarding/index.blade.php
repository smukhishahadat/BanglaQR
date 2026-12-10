@extends('layouts.app')
@section('title', 'Merchant onboarding')
@section('content')
<div class="head">
    <div><h1>Merchant onboarding</h1><p>Onboard merchants through the dashboard. The onboarding manager approves, sends back or rejects.</p></div>
    <a class="btn" href="{{ route($role.'.onboarding.create') }}">Onboard a merchant</a>
</div>

<p class="steps"><span class="on">1 Prepare</span> › <span class="on">2 Submit</span> › <b>3 Manager decides</b> › approve · send back to you · reject</p>

<div class="row" style="margin-bottom:14px">
    @php
        $tabs = [null => ['All', $counts->sum()], 'draft' => ['Drafts', $counts['draft'] ?? 0], 'pending' => ['With manager', $counts['pending'] ?? 0],
                 'returned' => ['Sent back', $counts['returned'] ?? 0], 'approved' => ['Approved', $counts['approved'] ?? 0], 'rejected' => ['Rejected', $counts['rejected'] ?? 0]];
    @endphp
    @foreach ($tabs as $key => [$label, $n])
        <a class="btn sm {{ ($status ?? null) == $key ? '' : 'ghost' }}" href="{{ route($role.'.onboarding.index', array_filter(['status' => $key, 'q' => request('q')])) }}">{{ $label }} ({{ $n }})</a>
    @endforeach
</div>

<div class="card">
    <form class="filters" method="get">
        @if ($status) <input type="hidden" name="status" value="{{ $status }}"> @endif
        <div class="q"><label for="q">Search</label><input id="q" name="q" value="{{ request('q') }}" placeholder="Business, code, phone, licence"></div>
        <button class="btn">Search</button>
    </form>
    <div class="tw"><table>
        <thead><tr><th>Merchant</th><th>Owner</th>@if ($role === 'admin') <th>Maker</th> @endif<th>Status</th><th>Manager's message</th><th>Updated</th><th></th></tr></thead>
        <tbody>
        @forelse ($merchants as $m)
            <tr>
                <td><a href="{{ route($role.'.onboarding.show', $m) }}"><b>{{ $m->business_name }}</b></a><div class="small muted mono">{{ $m->merchant_code }}</div></td>
                <td>{{ $m->user->name }}<div class="small muted">{{ $m->phone }}</div></td>
                @if ($role === 'admin') <td>{{ $m->onboarder?->name ?? '—' }}</td> @endif
                <td><x-badge :status="$m->status" /></td>
                <td class="small" style="max-width:260px">{{ in_array($m->status, ['returned', 'rejected']) ? \Illuminate\Support\Str::limit($m->review_note, 90) : '—' }}</td>
                <td class="small">{{ $m->updated_at->diffForHumans() }}</td>
                <td class="right">
                    @if ($m->isMakerEditable())
                        <a class="btn ghost sm" href="{{ route($role.'.onboarding.edit', $m) }}">{{ $m->status === 'returned' ? 'Fix & resubmit' : 'Continue' }}</a>
                    @else
                        <a class="btn ghost sm" href="{{ route($role.'.onboarding.show', $m) }}">View</a>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">Nothing here yet. <a href="{{ route($role.'.onboarding.create') }}">Onboard your first merchant</a>.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $merchants->links() }}
</div>
@endsection
