@extends('layouts.app')
@section('title', 'Search')
@section('content')
<div class="head"><div><h1>Search</h1><p>{{ $ready ? 'Your applications matching “'.$term.'”' : 'Type at least two characters in the search box above.' }}</p></div></div>
@if ($ready)
<div class="card">
    @forelse ($merchants as $m)
        <div class="row" style="padding:8px 0;border-bottom:1px solid #EDF2EF"><span class="mono small">{{ $m->applicationNo() }}</span><a href="{{ route('officer.onboarding.show', $m) }}"><b>{{ $m->business_name }}</b></a>
            <span class="small muted">{{ $m->phone }} · {{ $m->nid_no ?: 'no NID yet' }}</span><span class="spacer"></span>@include('officer.partials.stage', ['stage' => $m->stage()])</div>
    @empty <div class="empty">None of your applications match.</div> @endforelse
</div>
@endif
@endsection
