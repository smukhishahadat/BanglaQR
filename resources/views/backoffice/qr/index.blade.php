@extends('layouts.app')
@section('title', 'QR codes')
@section('content')
<div class="head">
    <div><h1>QR codes</h1><p>Every Bangla QR issued to merchants, from the portal, the dashboard or the partner API.</p></div>
    @if (\Illuminate\Support\Facades\Route::has($role.'.qr.create')) <a class="btn" href="{{ route($role.'.qr.create') }}">Generate QR</a> @endif
</div>
<div class="card">
    <form class="filters" method="get">
        <div class="q"><label for="q">Search</label><input id="q" name="q" value="{{ request('q') }}" placeholder="BQR-0012841, merchant, label, reference"></div>
        <div><label for="type">Type</label><select id="type" name="type"><option value="">All</option>@foreach (['static', 'dynamic'] as $v)<option value="{{ $v }}" @selected(request('type') === $v)>{{ ucfirst($v) }}</option>@endforeach</select></div>
        <div><label for="status">Status</label><select id="status" name="status"><option value="">All</option>@foreach (['active', 'used', 'disabled', 'expired'] as $v)<option value="{{ $v }}" @selected(request('status') === $v)>{{ ucfirst($v) }}</option>@endforeach</select></div>
        <div><label for="source">Created via</label><select id="source" name="source"><option value="">Anywhere</option><option value="portal" @selected(request('source') === 'portal')>Portal / dashboard</option><option value="api" @selected(request('source') === 'api')>Partner API</option></select></div>
        <button class="btn">Filter</button>
    </form>
    <div class="tw"><table>
        <thead><tr><th>QR ID</th><th>Merchant</th><th>Type</th><th>Label</th><th class="num">Amount</th><th>Created via</th><th>Status</th><th>Created</th></tr></thead>
        <tbody>
        @forelse ($qrs as $qr)
            <tr>
                <td class="mono"><a href="{{ route($role.'.qr.show', $qr) }}">{{ $qr->displayId() }}</a></td>
                <td><a href="{{ route($role.'.merchants.show', $qr->merchant_id) }}">{{ $qr->merchant->business_name }}</a></td>
                <td>{{ ucfirst($qr->type) }}</td>
                <td>{{ $qr->label }}@if ($qr->reference)<div class="sub mono">{{ $qr->reference }}</div>@endif</td>
                <td class="num">{{ $qr->amount ? '৳'.number_format($qr->amount, 2) : '—' }}</td>
                <td class="small">{{ $qr->apiClient ? 'API · '.$qr->apiClient->name : 'Portal' }}</td>
                <td><x-badge :status="$qr->displayStatus()" /></td>
                <td class="small">{{ $qr->created_at->format('d M Y') }}</td>
            </tr>
        @empty
            <tr><td colspan="8" class="empty">No QR codes match.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $qrs->links() }}
</div>
@endsection
