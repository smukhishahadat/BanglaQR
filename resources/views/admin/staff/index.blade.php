@extends('layouts.app')
@section('title', 'Users & roles')
@section('content')
<div class="head"><div><h1>Users &amp; roles</h1><p>Back-office accounts: staff, onboarding managers, acquiring officers, risk officers and accounts managers.</p></div>
    <a class="btn" href="{{ route('admin.staff.create') }}">Add staff member</a></div>
<div class="card">
    <div class="tw">
    <table>
        <thead><tr><th>Name</th><th>Role</th><th>Email</th><th>Phone</th><th>Status</th><th>Added</th><th></th></tr></thead>
        <tbody>
        @forelse ($staff as $u)
            <tr>
                <td><b>{{ $u->name }}</b></td><td>{{ ['manager' => 'Onboarding manager', 'officer' => 'Acquiring officer', 'risk' => 'Risk officer', 'accounts' => 'Accounts manager'][$u->role] ?? 'Staff' }}</td><td>{{ $u->email }}</td><td>{{ $u->phone ?: '—' }}</td>
                <td><x-badge :status="$u->is_active ? 'active' : 'disabled'" /></td>
                <td class="small">{{ $u->created_at->format('d M Y') }}</td>
                <td class="right">
                    <form method="post" action="{{ route('admin.staff.toggle', $u) }}">@csrf @method('PATCH')
                        <button class="btn sm {{ $u->is_active ? 'danger' : 'ghost' }}">{{ $u->is_active ? 'Deactivate' : 'Activate' }}</button></form>
                    @if ($u->role === 'officer')
                        @php $op = $u->officerProfile; @endphp
                        <details style="margin-top:8px;text-align:left"><summary class="btn ghost sm" style="list-style:none;cursor:pointer;display:inline-flex">Officer profile</summary>
                            <form method="post" action="{{ route('admin.staff.officer', $u) }}" class="filters" style="margin-top:10px;min-width:560px">@csrf @method('PUT')
                                <div><label>Employee ID</label><input name="employee_id" value="{{ $op?->employee_id ?? 'OFF-'.str_pad((string) $u->id, 4, '0', STR_PAD_LEFT) }}" required></div>
                                <div><label>Branch</label><input name="branch" value="{{ $op?->branch ?? 'Head office' }}" required></div>
                                <div><label>City</label><input name="city" value="{{ $op?->city ?? 'Dhaka' }}" required></div>
                                <div><label>Monthly target (approvals)</label><input name="monthly_target" type="number" min="0" value="{{ $op?->monthly_target ?? 0 }}" required></div>
                                <div><label>Commission per approval (৳)</label><input name="commission_per_approval" type="number" step="0.01" min="0" value="{{ $op?->commission_per_approval ?? 0 }}" required></div>
                                <div><label>Commission per QR (৳)</label><input name="commission_per_qr" type="number" step="0.01" min="0" value="{{ $op?->commission_per_qr ?? 0 }}" required></div>
                                <button class="btn sm">Save</button></form></details>
                    @endif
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
