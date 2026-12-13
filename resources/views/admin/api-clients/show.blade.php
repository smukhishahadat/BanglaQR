@extends('layouts.app')
@section('title', $client->name)
@section('content')
<div class="head">
    <div><h1>{{ $client->name }} <x-badge :status="$client->is_active ? 'active' : 'disabled'" /></h1>
        <p>{{ $client->contact_email ?: 'No contact email' }} · last used {{ $client->last_used_at?->diffForHumans() ?? 'never' }}</p></div>
    <div class="row">
        <a class="btn ghost" href="{{ route('admin.api-clients.index') }}">All clients</a>
        <a class="btn ghost" href="{{ route('admin.api-clients.edit', $client) }}">Edit</a>
        <form method="post" action="{{ route('admin.api-clients.toggle', $client) }}">@csrf @method('PATCH')
            <button class="btn {{ $client->is_active ? 'danger' : 'ghost' }}" @if ($client->is_active) onclick="return confirm('Revoke this client? Its key stops working immediately.')" @endif>{{ $client->is_active ? 'Revoke' : 'Re-enable' }}</button></form>
    </div>
</div>

@if (session('new_key'))
    <div class="flash warn"><b>Copy this API key now. It is shown only once.</b>
        <div class="payload mono" style="margin-top:8px;background:#fff">{{ session('new_key') }}</div>
        <div class="small" style="margin-top:6px">We store only a hash, so it can't be shown again. If it is lost, rotate the key.</div></div>
@endif

<div class="grid g2">
    <div class="card">
        <h2>Access</h2>
        <dl class="kv">
            <dt>API key</dt><dd class="mono">{{ $client->key_prefix }}…</dd>
            <dt>Permissions</dt><dd>@foreach ($client->scopes as $s)<span class="badge" style="margin:0 4px 4px 0">{{ $s }}</span>@endforeach</dd>
            <dt>Rate limit</dt><dd>{{ $client->rate_limit }} requests / minute</dd>
            <dt>Allowed IPs</dt><dd class="mono small">{{ $client->allowed_ips ? implode(', ', $client->allowed_ips) : 'Any address' }}</dd>
            <dt>QR codes created</dt><dd>{{ number_format($client->qr_codes_count) }}</dd>
            <dt>Webhook</dt><dd>{{ $client->webhook_url ?: '—' }}</dd>
            @if ($client->webhook_secret)<dt>Signing secret</dt><dd class="mono small" style="word-break:break-all">{{ $client->webhook_secret }}</dd>@endif
        </dl>
        <form method="post" action="{{ route('admin.api-clients.rotate', $client) }}" style="margin-top:14px" onsubmit="return confirm('Issue a new key? The current key stops working immediately.')">@csrf
            <button class="btn ghost">Rotate API key</button></form>
    </div>
    <div class="card">
        <h2>Linked merchants</h2>
        @forelse ($merchants as $m)
            <div class="row" style="padding:6px 0;border-bottom:1px solid #EDF2EF"><a href="{{ route('admin.merchants.show', $m) }}">{{ $m->business_name }}</a><span class="mono small muted">{{ $m->merchant_code }}</span><span class="spacer"></span><x-badge :status="$m->status" /></div>
        @empty <div class="empty">No merchants linked. The client can't create QR codes yet.</div> @endforelse
    </div>
</div>

<div class="card">
    <h2>Try it</h2>
<pre class="payload mono" style="white-space:pre-wrap;margin:0">curl -X POST {{ url('/api/partner/v1/qr') }} \
  -H "Authorization: Bearer YOUR_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{"merchant_code":"{{ $merchants->first()?->merchant_code ?? 'BQ12345678' }}","type":"dynamic","amount":250.00,"label":"Order 1042","external_ref":"order-1042"}'</pre>
    <p class="small muted" style="margin-bottom:0">Full reference: <a href="{{ asset('openapi/partner-api.yaml') }}">OpenAPI spec</a> and docs/partner-api.md.</p>
</div>

<div class="card">
    <h2>Recent QR codes</h2>
    <div class="tw"><table>
        <thead><tr><th>Created</th><th>Merchant</th><th>Type</th><th>External ref</th><th class="num">Amount</th><th>Status</th></tr></thead>
        <tbody>@forelse ($recentQr as $q)
            <tr><td class="small">{{ $q->created_at->format('d M, H:i') }}</td><td>{{ $q->merchant->business_name }}</td><td>{{ ucfirst($q->type) }}</td><td class="mono small">{{ $q->external_ref ?: '—' }}</td>
                <td class="num">{{ $q->amount ? '৳'.number_format($q->amount, 2) : '—' }}</td><td><x-badge :status="$q->displayStatus()" /></td></tr>
        @empty<tr><td colspan="6" class="empty">Nothing created yet.</td></tr>@endforelse</tbody>
    </table></div>
</div>

<div class="card">
    <h2>Webhook deliveries</h2>
    <div class="tw"><table>
        <thead><tr><th>When</th><th>Event</th><th>Status</th><th class="num">Attempts</th><th>Response</th><th></th></tr></thead>
        <tbody>@forelse ($deliveries as $d)
            <tr><td class="small">{{ $d->created_at->format('d M, H:i') }}</td><td class="mono small">{{ $d->event }}<div class="muted">{{ $d->payload['data']['txn_ref'] ?? '' }}</div></td>
                <td><x-badge :status="$d->status === 'delivered' ? 'success' : ($d->status === 'failed' ? 'failed' : 'pending')" /></td>
                <td class="num">{{ $d->attempts }}</td><td class="small">{{ $d->response_code ?: '—' }} {{ $d->last_error }}</td>
                <td class="right">@if ($d->status !== 'delivered')<form method="post" action="{{ route('admin.api-clients.deliveries.resend', [$client, $d]) }}">@csrf<button class="btn ghost sm">Resend</button></form>@endif</td></tr>
        @empty<tr><td colspan="6" class="empty">No webhook deliveries yet.</td></tr>@endforelse</tbody>
    </table></div>
    <p class="small muted" style="margin-bottom:0">Deliveries are sent by the queue worker: run <span class="mono">php artisan queue:work</span>.</p>
</div>
@endsection
