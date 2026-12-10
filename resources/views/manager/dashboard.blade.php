@extends('layouts.app')
@section('title', 'Onboarding')
@section('content')
<div class="head">
    <div><h1>Merchant onboarding</h1><p>Applications must be decided within {{ $sla }} hours of submission.</p></div>
    <a class="btn" href="{{ route('manager.applications.index', ['assigned' => 'unassigned']) }}">Assign the unassigned</a>
</div>

<div class="stats">
    <div class="stat hi"><span>Open applications</span><b>{{ $stats['open'] }}</b></div>
    <div class="stat"><span>Unassigned</span><b>{{ $stats['unassigned'] }}</b></div>
    <div class="stat"><span>Past SLA</span><b style="{{ $stats['overdue'] ? 'color:var(--bad)' : '' }}">{{ $stats['overdue'] }}</b></div>
    <div class="stat"><span>Waiting on merchant</span><b>{{ $stats['info'] }}</b></div>
    <div class="stat"><span>Returned to maker</span><b>{{ $stats['returned'] }}</b></div>
    <div class="stat"><span>Approval rate, 30 days</span><b>{{ $stats['rate'] !== null ? $stats['rate'].'%' : '—' }}</b><span class="small">{{ $stats['approved'] }} approved · {{ $stats['rejected'] }} rejected</span></div>
    <div class="stat"><span>Average time to decision</span><b>{{ $stats['hours'] !== null ? $stats['hours'].' h' : '—' }}</b></div>
</div>

<div class="grid g2">
    <div class="card">
        <h2>Queue age</h2>
        @foreach ($aging as $label => $n)
            <div class="hbar {{ $label === 'Past SLA' ? 'late' : '' }}"><span class="small">{{ $label }}</span><div><span style="width: {{ $n / $agingMax * 100 }}%"></span></div><b>{{ $n }}</b></div>
        @endforeach
    </div>
    <div class="card">
        <h2>Reviewer workload</h2>
        @forelse ($workload as $u)
            <div class="row" style="padding:7px 0;border-bottom:1px solid #EDF2EF"><span>{{ $u->name }}</span><span class="spacer"></span>
                <a href="{{ route('manager.applications.index', ['assigned' => $u->id]) }}"><b>{{ $u->open_count }}</b> open</a></div>
        @empty
            <div class="empty">No active staff to assign to. Ask an admin to add some.</div>
        @endforelse
    </div>
</div>

<div class="card">
    <div class="card-h"><h2>Longest waiting</h2><a class="small" href="{{ route('manager.applications.index') }}">Full queue</a></div>
    <div class="tw"><table>
        <thead><tr><th>Merchant</th><th>Waiting</th><th>Assigned to</th><th>Status</th></tr></thead>
        <tbody>
        @forelse ($oldest as $m)
            <tr>
                <td><a href="{{ route('manager.applications.show', $m) }}"><b>{{ $m->business_name }}</b></a></td>
                <td>{{ $m->created_at->diffForHumans(null, true) }} @if ($m->isOverdue()) <span class="tag">Past SLA</span> @endif</td>
                <td>{{ $m->assignee?->name ?? '—' }}</td>
                <td><x-badge :status="$m->status" /></td>
            </tr>
        @empty
            <tr><td colspan="4" class="empty">The queue is clear.</td></tr>
        @endforelse
        </tbody>
    </table></div>
</div>
@endsection
