@extends('layouts.app')
@section('title', 'My Merchants')
@section('content')
<div class="head"><div><h1>My merchants</h1><p>Every application you have lodged, and where it is in the pipeline.</p></div>
    <a class="btn" href="{{ route('officer.onboarding.create') }}">+ New merchant application</a></div>
<div class="row" style="margin-bottom:14px">
    <a class="btn sm {{ $stage ? 'ghost' : '' }}" href="{{ route('officer.onboarding.index', array_filter(['q' => request('q')])) }}">All ({{ $total }})</a>
    @foreach (\App\Models\Merchant::STAGES as $key => $label)
        <a class="btn sm {{ $stage === $key ? '' : 'ghost' }}" href="{{ route('officer.onboarding.index', array_filter(['stage' => $key, 'q' => request('q')])) }}">{{ $label }} ({{ $counts[$key] ?? 0 }})</a>
    @endforeach
</div>
<div class="card">
    <form class="filters" method="get">
        @if ($stage) <input type="hidden" name="stage" value="{{ $stage }}"> @endif
        <div class="q"><label for="q">Search</label><input id="q" name="q" value="{{ request('q') }}" placeholder="Name, application no., NID, phone, licence"></div>
        <button class="btn">Search</button>
    </form>
    <div class="tw"><table>
        <thead><tr><th>Application</th><th>Merchant</th><th>Category</th><th>Stage</th><th>KYC</th><th>Updated</th><th></th></tr></thead>
        <tbody>
        @forelse ($merchants as $m)
            @php $s = $m->stage(); @endphp
            <tr>
                <td class="mono">{{ $m->applicationNo() }}</td>
                <td><a href="{{ route('officer.onboarding.show', $m) }}"><b>{{ $m->business_name }}</b></a><div class="small muted">{{ $m->phone }} · {{ $m->city }}</div></td>
                <td>{{ $m->business_type }}</td>
                <td>@include('officer.partials.stage', ['stage' => $s])</td>
                <td>{{ $m->kycLabel() }}</td>
                <td class="small">{{ $m->updated_at->diffForHumans() }}</td>
                <td class="right"><a class="btn ghost sm" href="{{ route('officer.onboarding.show', $m) }}">{{ $s === 'qr_issued' ? 'View' : 'Review' }}</a></td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">No applications match.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $merchants->links() }}
</div>
@endsection
