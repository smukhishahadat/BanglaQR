@extends('layouts.app')
@section('title', $qr->label)
@section('content')
<div class="head">
    <div><h1>{{ $qr->label }} <x-badge :status="$qr->displayStatus()" /></h1>
        <p>{{ ucfirst($qr->type) }} QR @if($qr->reference) · <span class="mono">{{ $qr->reference }}</span>@endif @if($qr->expires_at) · expires {{ $qr->expires_at->format('d M, H:i') }}@endif</p></div>
    <div class="row">
        <a class="btn ghost" href="{{ route('merchant.qr.index') }}">All QR codes</a>
        <a class="btn ghost" href="{{ route('merchant.qr.download', $qr) }}">Download SVG</a>
        <button class="btn ghost" onclick="window.print()">Print</button>
        @if ($qr->status === 'active')
            <form method="post" action="{{ route('merchant.qr.disable', $qr) }}" onsubmit="return confirm('Disable this QR code? Payments will no longer be accepted.')">@csrf @method('PATCH')<button class="btn danger">Disable</button></form>
        @endif
    </div>
</div>

<div class="grid g2">
    <div class="card" style="background:transparent;border:0;padding:0">
        <div class="standee">
            <h3>{{ $merchant->business_name }}</h3>
            <div class="sub">Scan with any Bangla QR enabled app</div>
            <div class="qrbox">{!! $svg !!}</div>
            @if ($qr->amount) <div class="amt">৳{{ number_format($qr->amount, 2) }}</div> @endif
            <div class="foot">{{ $merchant->merchant_code }} · বাংলা QR</div>
        </div>
    </div>
    <div class="card no-print">
        <h2>Encoded details</h2>
        @php $acct = $fields[config('bangla_qr.account_tag')] ?? []; @endphp
        <dl class="kv">
            <dt>Initiation</dt><dd>{{ ($fields['01'] ?? '') === '12' ? 'Dynamic (12)' : 'Static (11)' }}</dd>
            <dt>Merchant ID</dt><dd class="mono">{{ $acct['01'] ?? '—' }}</dd>
            <dt>Category (MCC)</dt><dd>{{ $fields['52'] ?? '—' }}</dd>
            <dt>Currency</dt><dd>{{ ($fields['53'] ?? '') === '050' ? 'BDT (050)' : ($fields['53'] ?? '—') }}</dd>
            <dt>Amount</dt><dd>{{ $fields['54'] ?? 'Entered by payer' }}</dd>
            <dt>Name / city</dt><dd>{{ $fields['59'] ?? '' }} / {{ $fields['60'] ?? '' }}</dd>
            <dt>Bill reference</dt><dd class="mono">{{ $fields['62']['05'] ?? '—' }}</dd>
            <dt>CRC</dt><dd class="mono">{{ $fields['63'] ?? '' }}</dd>
        </dl>
        <h3 style="margin:18px 0 6px">Raw payload</h3>
        <div class="payload mono">{{ $qr->payload }}</div>
    </div>
</div>
@if (request()->boolean('print'))<script>window.addEventListener('load', () => window.print());</script>@endif
@endsection
