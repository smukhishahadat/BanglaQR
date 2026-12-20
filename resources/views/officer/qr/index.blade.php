@extends('layouts.app')
@section('title', 'QR Issuance')
@section('content')
<div class="head"><div><h1>QR issuance</h1><p>Issue a QR for approved merchants, then deliver the stand.</p></div></div>
<div class="card"><h2>Ready for a QR</h2>
    <div class="tw"><table>
        <thead><tr><th>Application</th><th>Merchant</th><th>Address</th><th></th></tr></thead>
        <tbody>@forelse ($ready as $m)
            <tr><td class="mono">{{ $m->applicationNo() }}</td><td><a href="{{ route('officer.onboarding.show', $m) }}"><b>{{ $m->business_name }}</b></a></td><td class="small">{{ $m->address ?: $m->city }}</td>
                <td class="right"><form method="post" action="{{ route('officer.qr.issue', $m) }}">@csrf<button class="btn sm">Issue QR</button></form></td></tr>
        @empty<tr><td colspan="4" class="empty">No approved merchants are waiting for a QR.</td></tr>@endforelse</tbody>
    </table></div></div>
<div class="card"><h2>QR codes for your merchants</h2>
    <div class="tw"><table>
        <thead><tr><th>QR ID</th><th>Merchant</th><th>Issued</th><th>Stand</th><th></th></tr></thead>
        <tbody>@forelse ($issued as $qr)
            <tr><td class="mono"><a href="{{ route('officer.qr.show', $qr) }}">{{ $qr->displayId() }}</a></td><td>{{ $qr->merchant->business_name }}</td>
                <td class="small">{{ $qr->created_at->format('j M Y') }}{{ $qr->issuer ? ' · '.$qr->issuer->name : '' }}</td>
                <td>@if ($qr->delivered_at)<span class="pill-s">Delivered {{ $qr->delivered_at->format('j M') }}</span>@else<span class="pill-s warn">Not delivered</span>@endif</td>
                <td class="right"><div class="row" style="justify-content:flex-end"><a class="btn ghost sm" href="{{ route('officer.qr.show', $qr) }}">Open</a>
                    @unless ($qr->delivered_at)<form method="post" action="{{ route('officer.qr.deliver', $qr) }}">@csrf @method('PATCH')<button class="btn sm">Mark delivered</button></form>@endunless</div></td></tr>
        @empty<tr><td colspan="5" class="empty">No QR codes yet.</td></tr>@endforelse</tbody>
    </table></div></div>
@endsection
