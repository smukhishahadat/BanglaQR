@extends('layouts.app')
@section('title', $qr->displayId())
@section('content')
<div class="head"><div><h1>{{ $qr->displayId() }}</h1><p>{{ $qr->merchant->business_name }} · {{ $qr->delivered_at ? 'stand delivered '.$qr->delivered_at->format('j M Y') : 'stand not delivered yet' }}</p></div>
    <div class="row"><a class="btn ghost" href="{{ route('officer.qr.index') }}">QR issuance</a>
        <a class="btn ghost" href="{{ route('officer.qr.download', $qr) }}">Download SVG</a>
        <button class="btn ghost" onclick="window.print()">Print</button>
        @unless ($qr->delivered_at)<form method="post" action="{{ route('officer.qr.deliver', $qr) }}">@csrf @method('PATCH')<button class="btn">Mark stand delivered</button></form>@endunless</div></div>
<div class="standee">
    <h3>{{ $qr->merchant->business_name }}</h3>
    <div class="sub" style="color:var(--ink-soft)">Scan with any Bangla QR enabled app</div>
    <div class="qrbox" style="margin-top:12px">{!! $svg !!}</div>
    <div class="foot">{{ $qr->merchant->merchant_code }} · {{ $qr->displayId() }}</div>
</div>
@if ($print)<script>window.addEventListener('load', () => window.print());</script>@endif
@endsection
