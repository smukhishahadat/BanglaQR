@extends('layouts.app')
@section('title', $client ? 'Edit '.$client->name : 'New API client')
@section('content')
@php
    $v = fn ($k, $d = null) => old($k, $client?->{$k} ?? $d);
    $scopes = old('scopes', $client?->scopes ?? ['qr:create', 'qr:read']);
    $linked = old('merchant_ids', $client ? $client->merchants->pluck('id')->all() : []);
    $ips = old('allowed_ips', implode("\n", $client?->allowed_ips ?? []));
@endphp
<div class="head"><h1>{{ $client ? 'Edit '.$client->name : 'New API client' }}</h1>
    <a class="btn ghost" href="{{ $client ? route('admin.api-clients.show', $client) : route('admin.api-clients.index') }}">Cancel</a></div>

<form method="post" action="{{ $client ? route('admin.api-clients.update', $client) : route('admin.api-clients.store') }}">
    @csrf @if ($client) @method('PUT') @endif
    <div class="grid g2">
        <div class="card">
            <h2>Client</h2>
            <div class="f"><label for="name">Name</label><input id="name" name="name" value="{{ $v('name') }}" required></div>
            <div class="f"><label for="contact_email">Technical contact email</label><input id="contact_email" name="contact_email" type="email" value="{{ $v('contact_email') }}"></div>
            <div class="f"><label>Permissions</label>
                @foreach (\App\Models\ApiClient::SCOPES as $key => $label)
                    <label style="font-weight:400;display:flex;gap:8px;align-items:center;margin:2px 0"><input type="checkbox" name="scopes[]" value="{{ $key }}" style="width:auto" @checked(in_array($key, $scopes))> <span><span class="mono">{{ $key }}</span> · {{ $label }}</span></label>
                @endforeach</div>
            <div class="fgrid">
                <div class="f"><label for="rate_limit">Rate limit (requests / minute)</label><input id="rate_limit" name="rate_limit" type="number" min="1" max="6000" value="{{ $v('rate_limit', 60) }}" required></div>
            </div>
            <div class="f"><label for="allowed_ips">Allowed IP addresses</label><textarea id="allowed_ips" name="allowed_ips" rows="3" placeholder="One per line. IPs or CIDR ranges, e.g. 203.0.113.10 or 198.51.100.0/24">{{ $ips }}</textarea>
                <div class="hint">Leave empty to allow any address. Strongly recommended for production.</div></div>
            <div class="f"><label for="webhook_url">Webhook URL</label><input id="webhook_url" name="webhook_url" value="{{ $v('webhook_url') }}" placeholder="https://partner.example.com/hooks/bangla-qr">
                <div class="hint">We POST payment events for QR codes this client created. HTTPS only in production.</div></div>
        </div>
        <div class="card">
            <h2>Linked merchants</h2>
            <p class="muted small" style="margin-top:0">The client can only create QR codes for these merchants. Only approved merchants are listed.</p>
            <div style="max-height:420px;overflow:auto;border:1px solid var(--line);border-radius:8px;padding:8px 12px">
                @forelse ($merchants as $m)
                    <label style="font-weight:400;display:flex;gap:8px;align-items:center;margin:3px 0"><input type="checkbox" name="merchant_ids[]" value="{{ $m->id }}" style="width:auto" @checked(in_array($m->id, $linked))> {{ $m->business_name }} <span class="mono small muted">{{ $m->merchant_code }}</span></label>
                @empty <div class="empty">No approved merchants yet.</div> @endforelse
            </div>
        </div>
    </div>
    <button class="btn">{{ $client ? 'Save changes' : 'Create API client' }}</button>
</form>
@endsection
