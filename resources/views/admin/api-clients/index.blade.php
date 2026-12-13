@extends('layouts.app')
@section('title', 'API clients')
@section('content')
<div class="head">
    <div><h1>API clients</h1><p>Third parties that create Bangla QR codes for linked merchants through the API.</p></div>
    <div class="row">
        <a class="btn ghost" href="{{ asset('openapi/partner-api.yaml') }}">OpenAPI spec</a>
        <a class="btn" href="{{ route('admin.api-clients.create') }}">New API client</a>
    </div>
</div>
<div class="card">
    <div class="tw"><table>
        <thead><tr><th>Client</th><th>Key</th><th>Status</th><th class="num">Merchants</th><th class="num">QR codes</th><th>Webhook</th><th>Last used</th></tr></thead>
        <tbody>
        @forelse ($clients as $c)
            <tr>
                <td><a href="{{ route('admin.api-clients.show', $c) }}"><b>{{ $c->name }}</b></a><div class="small muted">{{ $c->contact_email }}</div></td>
                <td class="mono">{{ $c->key_prefix }}…</td>
                <td><x-badge :status="$c->is_active ? 'active' : 'disabled'" /></td>
                <td class="num">{{ $c->merchants_count }}</td>
                <td class="num">{{ $c->qr_codes_count }}</td>
                <td class="small">{{ $c->webhook_url ? 'On' : '—' }}</td>
                <td class="small">{{ $c->last_used_at?->diffForHumans() ?? 'Never' }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">No API clients yet.</td></tr>
        @endforelse
        </tbody>
    </table></div>
</div>
@endsection
