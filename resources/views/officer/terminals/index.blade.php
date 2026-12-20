@extends('layouts.app')
@section('title', 'Terminal Requests')
@section('content')
<div class="head"><div><h1>Terminal requests</h1><p>Ask operations for QR stands, soundboxes or POS terminals for your approved merchants.</p></div></div>
<div class="grid g2">
    <div class="card"><h2>New request</h2>
        <form method="post" action="{{ route('officer.terminals.store') }}">@csrf
            <div class="f"><label for="merchant_id">Merchant</label><select id="merchant_id" name="merchant_id" required><option value="">Choose…</option>@foreach ($merchants as $m)<option value="{{ $m->id }}" @selected((string) old('merchant_id') === (string) $m->id)>{{ $m->business_name }}</option>@endforeach</select></div>
            <div class="fgrid">
                <div class="f"><label for="type">Type</label><select id="type" name="type">@foreach (config('bangla_qr.terminal_types') as $k => $v)<option value="{{ $k }}" @selected(old('type') === $k)>{{ $v }}</option>@endforeach</select></div>
                <div class="f"><label for="quantity">Quantity</label><input id="quantity" name="quantity" type="number" min="1" max="20" value="{{ old('quantity', 1) }}" required></div>
            </div>
            <div class="f"><label for="notes">Notes (optional)</label><input id="notes" name="notes" maxlength="255" value="{{ old('notes') }}"></div>
            <button class="btn">Send request</button>
        </form>
        @if ($merchants->isEmpty())<p class="hint">You have no approved merchants yet.</p>@endif
    </div>
    <div class="card"><h2>Your requests</h2>
        <div class="tw"><table>
            <thead><tr><th>Request</th><th>Merchant</th><th>Item</th><th>Status</th></tr></thead>
            <tbody>@forelse ($requests as $r)
                <tr><td class="mono small">{{ $r->reference }}<div class="sub">{{ $r->created_at->format('j M') }}</div></td><td>{{ $r->merchant->business_name }}</td><td>{{ $r->quantity }} × {{ $r->typeLabel() }}</td>
                    <td><x-badge :status="$r->status" />@if ($r->response_note)<div class="sub">{{ $r->response_note }}</div>@endif</td></tr>
            @empty<tr><td colspan="4" class="empty">No requests yet.</td></tr>@endforelse</tbody>
        </table></div>{{ $requests->links() }}
    </div>
</div>
@endsection
