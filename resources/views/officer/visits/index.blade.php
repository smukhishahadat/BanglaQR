@extends('layouts.app')
@section('title', 'Visit Schedule')
@section('content')
<div class="head"><div><h1>Visit schedule</h1><p>Field verifications, stand deliveries, training and follow-ups.</p></div></div>
<div class="grid g2">
    <div class="card"><h2>Schedule a visit</h2>
        <form method="post" action="{{ route('officer.visits.store') }}">@csrf
            <div class="f"><label for="merchant_id">Merchant</label><select id="merchant_id" name="merchant_id" required><option value="">Choose…</option>
                @foreach ($merchants as $m)<option value="{{ $m->id }}" @selected((string) old('merchant_id', $preselect) === (string) $m->id)>{{ $m->business_name }}</option>@endforeach</select></div>
            <div class="f"><label for="purpose">Purpose</label><select id="purpose" name="purpose">@foreach (config('bangla_qr.visit_purposes') as $k => $v)<option value="{{ $k }}" @selected(old('purpose') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="f"><label for="scheduled_at">When</label><input id="scheduled_at" type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at') }}" min="{{ now()->format('Y-m-d\TH:i') }}" required></div>
            <button class="btn">Schedule</button>
        </form>
    </div>
    <div class="card"><h2>Upcoming</h2>
        @php $groups = $upcoming->groupBy(fn ($v) => $v->scheduled_at->format('Y-m-d')); @endphp
        @forelse ($groups as $day => $items)
            @php $d = \Illuminate\Support\Carbon::parse($day); @endphp
            <h3 style="margin:10px 0 4px">{{ $d->isToday() ? 'Today' : ($d->isTomorrow() ? 'Tomorrow' : $d->format('D, j M')) }}</h3>
            @foreach ($items as $v)
                <div style="padding:8px 0;border-bottom:1px solid #EDF2EF">
                    <div class="row"><b>{{ $v->scheduled_at->format('H:i') }}</b><span>{{ $v->purposeLabel() }}</span><span class="small muted">{{ $v->merchant->business_name }}, {{ $v->merchant->address ?: $v->merchant->city }}</span></div>
                    <div class="row" style="margin-top:6px;align-items:flex-start">
                        <details><summary class="btn sm" style="list-style:none;cursor:pointer;display:inline-flex">Complete</summary>
                            <form method="post" action="{{ route('officer.visits.complete', $v) }}" class="filters" style="margin-top:8px">@csrf
                                <div><label>Result</label><select name="result"><option value="ok">All good</option><option value="issues">Issues found</option></select></div>
                                <div class="q"><label>Outcome</label><input name="outcome" required maxlength="500"></div><button class="btn sm">Save</button></form></details>
                        <form method="post" action="{{ route('officer.visits.cancel', $v) }}">@csrf<button class="btn ghost sm">Cancel</button></form>
                    </div>
                </div>
            @endforeach
        @empty <div class="empty">No visits scheduled.</div> @endforelse
    </div>
</div>
<div class="card"><h2>Recent visits</h2>
    <div class="tw"><table>
        <thead><tr><th>When</th><th>Merchant</th><th>Purpose</th><th>Status</th><th>Outcome</th></tr></thead>
        <tbody>@forelse ($past as $v)
            <tr><td class="small">{{ $v->scheduled_at->format('j M, H:i') }}</td><td>{{ $v->merchant->business_name }}</td><td>{{ $v->purposeLabel() }}</td>
                <td><x-badge :status="$v->status === 'done' ? 'success' : 'disabled'" /></td><td class="small">{{ $v->outcome ?: '—' }}</td></tr>
        @empty<tr><td colspan="5" class="empty">Nothing yet.</td></tr>@endforelse</tbody>
    </table></div></div>
@endsection
