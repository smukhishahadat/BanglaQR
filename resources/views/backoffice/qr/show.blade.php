@extends('layouts.app')
@section('title', $qr->displayId())
@section('content')
<div class="head">
    <div><h1>{{ $qr->label }} <x-badge :status="$qr->displayStatus()" /></h1>
        <p><span class="mono">{{ $qr->displayId() }}</span> · {{ ucfirst($qr->type) }} QR · <a href="{{ route($role.'.merchants.show', $qr->merchant_id) }}">{{ $qr->merchant->business_name }}</a></p></div>
    <div class="row">
        <a class="btn ghost" href="{{ route($role.'.qr.index') }}">All QR codes</a>
        <a class="btn ghost" href="{{ route($role.'.qr.download', $qr) }}">Download SVG</a>
        <button class="btn" onclick="window.print()">Print</button>
        @if ($canDisable && $qr->status === 'active')
            <form method="post" action="{{ route($role.'.qr.disable', $qr) }}" onsubmit="return confirm('Disable this QR code? Payments on it will no longer be accepted.')">@csrf @method('PATCH')<button class="btn danger">Disable</button></form>
        @endif
    </div>
</div>

<div class="grid g2">
    <div class="card" style="background:transparent;border:0;padding:0">
        <div class="standee">
            <h3>{{ $qr->merchant->business_name }}</h3>
            <div class="sub" style="color:var(--ink-soft)">Scan with any Bangla QR enabled app</div>
            <div class="qrbox" style="margin-top:12px">{!! $svg !!}</div>
            @if ($qr->amount) <div class="amt">৳{{ number_format($qr->amount, 2) }}</div> @endif
            <div class="foot">{{ $qr->merchant->merchant_code }} · {{ $qr->displayId() }}</div>
        </div>
    </div>
    <div class="card no-print">
        <h2>Details</h2>
        @php $acct = $fields[config('bangla_qr.account_tag')] ?? []; @endphp
        <dl class="kv">
            <dt>Created</dt><dd>{{ $qr->created_at->format('d M Y, H:i') }} via {{ $qr->apiClient ? 'partner API ('.$qr->apiClient->name.')' : 'portal' }}</dd>
            @if ($qr->external_ref)<dt>External ref</dt><dd class="mono">{{ $qr->external_ref }}</dd>@endif
            @if ($qr->reference)<dt>Bill reference</dt><dd class="mono">{{ $qr->reference }}</dd>@endif
            @if ($qr->expires_at)<dt>Expires</dt><dd>{{ $qr->expires_at->format('d M Y, H:i') }}</dd>@endif
            <dt>Payments</dt><dd>{{ $payments }} successful</dd>
            <dt>Merchant ID</dt><dd class="mono">{{ $acct['01'] ?? '—' }}</dd>
            <dt>Category (MCC)</dt><dd>{{ $fields['52'] ?? '—' }}</dd>
            <dt>Amount</dt><dd>{{ $fields['54'] ?? 'Entered by payer' }}</dd>
            <dt>CRC</dt><dd class="mono">{{ $fields['63'] ?? '' }}</dd>
        </dl>
        <h3 style="margin:16px 0 6px">Raw payload</h3>
        <div class="payload mono">{{ $qr->payload }}</div>
    </div>
</div>
@if ($print)<script>window.addEventListener('load', () => window.print());</script>@endif
@endsection
