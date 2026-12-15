@extends('layouts.app')
@section('title', 'Search')
@section('content')
@php $hasQr = \Illuminate\Support\Facades\Route::has($role.'.qr.show'); @endphp
<div class="head"><div><h1>Search</h1><p>{{ $ready ? 'Results for “'.$term.'”' : 'Type at least two characters in the search box above.' }}</p></div></div>
@if ($ready)
<div class="card"><h2>Merchants</h2>
    @forelse ($merchants as $m)
        <div class="row" style="padding:7px 0;border-bottom:1px solid #EDF2EF"><a href="{{ route($role.'.merchants.show', $m) }}"><b>{{ $m->business_name }}</b></a><span class="mono small muted">{{ $m->merchant_code }}</span><span class="small muted">{{ $m->phone }}</span><span class="spacer"></span><x-badge :status="$m->status" /></div>
    @empty <div class="empty">No merchants found.</div> @endforelse
</div>
<div class="card"><h2>QR codes</h2>
    @forelse ($qrs as $q)
        <div class="row" style="padding:7px 0;border-bottom:1px solid #EDF2EF">
            @if ($hasQr)<a class="mono" href="{{ route($role.'.qr.show', $q) }}"><b>{{ $q->displayId() }}</b></a>@else<b class="mono">{{ $q->displayId() }}</b>@endif
            <span>{{ $q->label }}</span><span class="small muted">{{ $q->merchant->business_name }} · {{ ucfirst($q->type) }}</span><span class="spacer"></span><x-badge :status="$q->displayStatus()" /></div>
    @empty <div class="empty">No QR codes found.</div> @endforelse
</div>
<div class="card"><h2>Transactions</h2>
    @forelse ($transactions as $t)
        <div class="row" style="padding:7px 0;border-bottom:1px solid #EDF2EF"><a class="mono" href="{{ route($role.'.transactions.index', ['q' => $t->psp_ref]) }}"><b>{{ $t->psp_ref }}</b></a><span>{{ $t->merchant->business_name }}</span><span class="small muted">{{ $t->paid_at?->format('d M, H:i') }}</span><span class="spacer"></span><b>৳{{ number_format($t->amount, 2) }}</b><x-badge :status="$t->status" /></div>
    @empty <div class="empty">No transactions found.</div> @endforelse
</div>
@endif
@endsection
