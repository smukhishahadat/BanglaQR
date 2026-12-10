@extends('layouts.app')
@section('title', 'Merchants')
@section('content')
<div class="head"><div><h1>Merchants</h1><p>Onboarding queue and active acquiring accounts.</p></div>
    @if (in_array($role, ['admin', 'staff'])) <a class="btn" href="{{ route($role.'.onboarding.create') }}">Onboard a merchant</a> @endif</div>

<div class="row" style="margin-bottom:14px">
    @foreach ([null => 'All', 'pending' => 'Pending', 'info_requested' => 'Info requested', 'approved' => 'Approved', 'suspended' => 'Suspended', 'rejected' => 'Rejected'] as $key => $label)
        <a class="btn sm {{ ($status ?? null) == $key ? '' : 'ghost' }}" href="{{ route($role.'.merchants.index', array_filter(['status' => $key, 'q' => request('q')])) }}">
            {{ $label }} @if ($key) ({{ $counts[$key] ?? 0 }}) @endif
        </a>
    @endforeach
</div>

<div class="card">
    <form class="filters" method="get">
        @if ($status) <input type="hidden" name="status" value="{{ $status }}"> @endif
        <div><label for="assigned">Assignment</label><select id="assigned" name="assigned"><option value="">Everyone</option><option value="me" @selected(request('assigned') === 'me')>Assigned to me</option></select></div>
        <div class="q"><label for="q">Search</label><input id="q" name="q" value="{{ request('q') }}" placeholder="Name, merchant code, phone, licence"></div>
        <button class="btn">Search</button>
    </form>
    <div class="tw">
    <table>
        <thead><tr><th>Merchant</th><th>Code</th><th>Owner</th><th>Category</th><th>MDR</th><th>Status</th><th>Applied</th></tr></thead>
        <tbody>
        @forelse ($merchants as $m)
            <tr>
                <td><a href="{{ route($role.'.merchants.show', $m) }}"><b>{{ $m->business_name }}</b></a><div class="small muted">{{ $m->city }}</div></td>
                <td class="mono">{{ $m->merchant_code }}</td>
                <td>{{ $m->user->name }}<div class="small muted">{{ $m->phone }}</div></td>
                <td>{{ $m->business_type }}</td>
                <td>{{ rtrim(rtrim(number_format($m->mdr_percent, 2), '0'), '.') }}%</td>
                <td><x-badge :status="$m->status" /></td>
                <td class="small">{{ $m->created_at->format('d M Y') }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">No merchants match.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    {{ $merchants->links() }}
</div>
@endsection
