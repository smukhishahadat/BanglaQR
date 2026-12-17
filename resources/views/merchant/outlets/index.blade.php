@extends('layouts.app')
@section('title', 'Outlets & Cashiers')
@section('content')
<div class="head"><div><h1>Outlets &amp; cashiers</h1><p>Your branches and the counters at each. Put a QR at each counter to see who collected what.</p></div></div>

<div class="card">
    <h2>Add an outlet</h2>
    <form method="post" action="{{ route('merchant.outlets.store') }}" class="filters">
        @csrf
        <div><label for="name">Name</label><input id="name" name="name" value="{{ old('name') }}" placeholder="e.g. Mirpur 10" required></div>
        <div class="q"><label for="address">Address</label><input id="address" name="address" value="{{ old('address') }}"></div>
        <button class="btn">Add outlet</button>
    </form>
</div>

@forelse ($outlets as $o)
<div class="card">
    <div class="card-h">
        <div><h2 style="margin:0">{{ $o->name }} <x-badge :status="$o->isActive() ? 'active' : 'disabled'" /></h2><div class="small muted">{{ $o->address ?: 'No address' }}</div></div>
        <div class="row">
            <details><summary class="btn ghost sm" style="list-style:none;cursor:pointer">Edit</summary>
                <form method="post" action="{{ route('merchant.outlets.update', $o) }}" class="filters" style="margin-top:10px">@csrf @method('PUT')
                    <div><label>Name</label><input name="name" value="{{ $o->name }}" required></div>
                    <div class="q"><label>Address</label><input name="address" value="{{ $o->address }}"></div>
                    <button class="btn sm">Save</button></form></details>
            <form method="post" action="{{ route('merchant.outlets.toggle', $o) }}">@csrf @method('PATCH')<button class="btn {{ $o->isActive() ? 'danger' : 'ghost' }} sm">{{ $o->isActive() ? 'Close outlet' : 'Reopen' }}</button></form>
        </div>
    </div>

    <div class="tw"><table>
        <thead><tr><th>Counter</th><th>Cashier</th><th>Phone</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse ($o->cashiers as $c)
            <tr><td><b>{{ $c->counter }}</b></td><td>{{ $c->name }}</td><td class="small">{{ $c->phone ?: '—' }}</td>
                <td><x-badge :status="$c->is_active ? 'active' : 'disabled'" /></td>
                <td class="right"><div class="row" style="justify-content:flex-end">
                    <form method="post" action="{{ route('merchant.cashiers.toggle', $c) }}">@csrf @method('PATCH')<button class="btn ghost sm">{{ $c->is_active ? 'Deactivate' : 'Reactivate' }}</button></form>
                    <form method="post" action="{{ route('merchant.cashiers.destroy', $c) }}" onsubmit="return confirm('Remove this cashier?')">@csrf @method('DELETE')<button class="btn danger sm">Remove</button></form></div></td></tr>
        @empty
            <tr><td colspan="5" class="empty">No counters yet.</td></tr>
        @endforelse
        </tbody>
    </table></div>

    @if ($o->isActive())
    <form method="post" action="{{ route('merchant.cashiers.store') }}" class="filters" style="margin:14px 0 0">
        @csrf <input type="hidden" name="outlet_id" value="{{ $o->id }}">
        <div><label>Counter</label><input name="counter" placeholder="Counter 1" required></div>
        <div><label>Cashier name</label><input name="name" required></div>
        <div><label>Phone (optional)</label><input name="phone"></div>
        <button class="btn ghost">Add cashier</button>
    </form>
    @endif
</div>
@empty
<div class="card"><div class="empty">No outlets yet. Add your first one above.</div></div>
@endforelse

<p class="small muted">To credit payments to a counter, create a QR under <a href="{{ route('merchant.qr.create') }}">My QR Codes</a> and choose its outlet and counter. Payments on a QR with no counter are counted under "all outlets" only. Cashiers are records for reporting: they do not sign in.</p>
@endsection
