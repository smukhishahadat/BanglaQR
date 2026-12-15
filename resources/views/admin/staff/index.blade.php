@extends('layouts.app')
@section('title', 'Users & roles')
@section('content')
<div class="head"><div><h1>Users &amp; roles</h1><p>Back-office accounts: staff, onboarding managers, acquirer officers and accounts managers.</p></div>
    <a class="btn" href="{{ route('admin.staff.create') }}">Add staff member</a></div>
<div class="card">
    <div class="tw">
    <table>
        <thead><tr><th>Name</th><th>Role</th><th>Email</th><th>Phone</th><th>Status</th><th>Added</th><th></th></tr></thead>
        <tbody>
        @forelse ($staff as $u)
            <tr>
                <td><b>{{ $u->name }}</b></td><td>{{ ['manager' => 'Onboarding manager', 'officer' => 'Acquirer officer', 'accounts' => 'Accounts manager'][$u->role] ?? 'Staff' }}</td><td>{{ $u->email }}</td><td>{{ $u->phone ?: '—' }}</td>
                <td><x-badge :status="$u->is_active ? 'active' : 'disabled'" /></td>
                <td class="small">{{ $u->created_at->format('d M Y') }}</td>
                <td class="right">
                    <form method="post" action="{{ route('admin.staff.toggle', $u) }}">@csrf @method('PATCH')
                        <button class="btn sm {{ $u->is_active ? 'danger' : 'ghost' }}">{{ $u->is_active ? 'Deactivate' : 'Activate' }}</button></form>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">No staff accounts yet.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    {{ $staff->links() }}
</div>
@endsection
