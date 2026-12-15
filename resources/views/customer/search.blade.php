@extends('layouts.app')
@section('title', 'Search')
@section('content')
<div class="head"><div><h1>Search</h1><p>{{ $ready ? 'Results for “'.$term.'”' : 'Type at least two characters in the search box above.' }}</p></div></div>
@if ($ready)
<div class="card"><h2>Payments</h2>
    @forelse ($payments as $t)
        <div class="row" style="padding:7px 0;border-bottom:1px solid #EDF2EF"><a class="mono" href="{{ route('customer.payments.show', $t) }}"><b>{{ $t->psp_ref }}</b></a><span>{{ $t->merchant->business_name }}</span><span class="small muted">{{ $t->paid_at?->format('j M, H:i') }}</span><span class="spacer"></span><b>৳{{ number_format($t->amount) }}</b></div>
    @empty <div class="empty">No payments found.</div> @endforelse
</div>
<div class="card"><h2>Merchants</h2>
    @forelse ($merchants as $m)
        <div class="row" style="padding:7px 0;border-bottom:1px solid #EDF2EF"><b>{{ $m->business_name }}</b><span class="small muted">{{ $m->city }}</span><span class="spacer"></span>@if ($m->isApproved())<a class="btn sm" href="{{ route('customer.pay.merchant', $m) }}">Pay</a>@endif</div>
    @empty <div class="empty">No merchants you have paid or saved match.</div> @endforelse
</div>
@endif
@endsection
