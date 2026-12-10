@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
<div class="head">
    <div><h1>Dashboard</h1><p>{{ now()->format('l, d F Y') }}</p></div>
    <div class="row">
        <a class="btn ghost" href="{{ route($role.'.settlements.index') }}">Settlements</a>
        <a class="btn ghost" href="{{ route($role.'.merchants.index', ['status' => 'pending']) }}">Review applications</a>
        <a class="btn" href="{{ route($role.'.onboarding.create') }}">Onboard a merchant</a>
    </div>
</div>

<div class="stats">
    <div class="stat hi"><span>Volume today</span><b>৳{{ number_format($stats['today'], 2) }}</b></div>
    <div class="stat"><span>Volume, last 30 days</span><b>৳{{ number_format($stats['volume30'], 2) }}</b></div>
    <div class="stat"><span>MDR earned, 30 days</span><b>৳{{ number_format($stats['mdr30'], 2) }}</b></div>
    <div class="stat"><span>Awaiting settlement (net)</span><b>৳{{ number_format($stats['unsettled'], 2) }}</b></div>
    <div class="stat"><span>Active merchants</span><b>{{ number_format($stats['merchants']) }}</b></div>
    <div class="stat"><span>Applications pending</span><b>{{ $stats['pending'] }}</b></div>
</div>

<div class="grid g2">
    <div class="card">
        <h2>Last 7 days</h2>
        <div class="bars" role="img" aria-label="Daily successful volume for the last seven days">
            @foreach ($series as $d)
                <div class="bar" title="{{ $d['date'] }}: ৳{{ number_format($d['total'], 2) }}">
                    <em>{{ $d['total'] >= 1000 ? number_format($d['total'] / 1000, 1).'k' : number_format($d['total']) }}</em>
                    <div style="height: {{ max(2, round($d['total'] / $max * 100)) }}%"></div>
                    <small>{{ $d['label'] }}</small>
                </div>
            @endforeach
        </div>
    </div>

    <div class="card">
        <div class="card-h"><h2>Applications waiting</h2><a class="small" href="{{ route($role.'.merchants.index', ['status' => 'pending']) }}">View all</a></div>
        @forelse ($pendingMerchants as $m)
            <div class="row" style="padding:8px 0;border-bottom:1px solid #EDF2EF">
                <div><a href="{{ route($role.'.merchants.show', $m) }}"><b>{{ $m->business_name }}</b></a><div class="small muted">{{ $m->business_type }} · {{ $m->city }}</div></div>
                <span class="spacer"></span><span class="small muted">{{ $m->created_at->diffForHumans() }}</span>
            </div>
        @empty
            <div class="empty">No applications waiting.</div>
        @endforelse
    </div>
</div>

<div class="card">
    <div class="card-h"><h2>Latest transactions</h2><a class="small" href="{{ route($role.'.transactions.index') }}">All transactions</a></div>
    @include('backoffice.partials.transactions-table', ['transactions' => $recent])
</div>
@endsection
