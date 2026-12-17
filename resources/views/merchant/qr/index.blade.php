@extends('layouts.app')
@section('title', 'QR codes')
@section('content')
<div class="head"><div><h1>QR codes</h1><p>Static codes stay at your counter. Dynamic codes carry an amount for one bill.</p></div>
    @if ($merchant->isApproved()) <a class="btn" href="{{ route('merchant.qr.create') }}">New QR code</a> @endif</div>
@include('merchant.partials.status-banner')
<div class="card">
    <div class="tw">
    <table>
        <thead><tr><th>Label</th><th>Type</th><th>Reference</th><th class="num">Amount</th><th>Status</th><th>Created</th><th></th></tr></thead>
        <tbody>
        @forelse ($qrCodes as $qr)
            <tr>
                <td><a href="{{ route('merchant.qr.show', $qr) }}"><b>{{ $qr->label }}</b></a>@if ($qr->cashier)<div class="small muted">{{ $qr->outlet?->name }} · {{ $qr->cashier->counter }}</div>@elseif ($qr->outlet)<div class="small muted">{{ $qr->outlet->name }}</div>@endif @if ($qr->apiClient)<div class="small muted">Created by {{ $qr->apiClient->name }} (API)</div>@endif</td>
                <td>{{ ucfirst($qr->type) }}</td>
                <td class="mono">{{ $qr->reference ?: '—' }}</td>
                <td class="num">{{ $qr->amount ? '৳'.number_format($qr->amount, 2) : 'Payer enters' }}</td>
                <td><x-badge :status="$qr->displayStatus()" /></td>
                <td class="small">{{ $qr->created_at->format('d M Y') }}</td>
                <td class="right"><a class="btn ghost sm" href="{{ route('merchant.qr.show', $qr) }}">Open</a></td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">No QR codes yet.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    {{ $qrCodes->links() }}
</div>
@endsection
