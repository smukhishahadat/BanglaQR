@extends('layouts.app')
@section('title', 'Saved Merchants')
@section('content')
<div class="head"><div><h1>Saved merchants</h1><p>Pay places you use often without scanning. Save one from a payment receipt.</p></div></div>
<div class="card">
    @forelse ($merchants as $m)
        <div class="acct">
            <span class="ic">{{ mb_strtoupper(mb_substr($m->business_name, 0, 1)) }}</span>
            <span class="grow"><b>{{ $m->business_name }}</b><small>{{ $m->business_type }} · {{ $m->city }}</small></span>
            @if ($m->isApproved()) <a class="btn sm" href="{{ route('customer.pay.merchant', $m) }}">Pay</a> @else <span class="pill-s warn">Unavailable</span> @endif
            <form method="post" action="{{ route('customer.merchants.destroy', $m) }}">@csrf @method('DELETE')<button class="btn ghost sm">Remove</button></form>
        </div>
    @empty
        <div class="empty">No saved merchants yet. Open a payment in <a href="{{ route('customer.payments.index') }}">Payment History</a> and choose <b>Save merchant</b>.</div>
    @endforelse
</div>
@endsection
