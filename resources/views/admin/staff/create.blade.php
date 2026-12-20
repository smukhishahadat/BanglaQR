@extends('layouts.app')
@section('title', 'Add staff member')
@section('content')
<div class="head"><h1>Add staff member</h1><a class="btn ghost" href="{{ route('admin.staff.index') }}">Cancel</a></div>
<div class="card" style="max-width:640px">
    <form method="post" action="{{ route('admin.staff.store') }}">
        @csrf
        <div class="fgrid">
            <div class="f"><label for="name">Full name</label><input id="name" name="name" value="{{ old('name') }}" required></div>
            <div class="f"><label for="phone">Phone</label><input id="phone" name="phone" value="{{ old('phone') }}"></div>
            <div class="f"><label for="email">Email</label><input id="email" name="email" type="email" value="{{ old('email') }}" required></div>
            <div class="f"><label for="role">Role</label><select id="role" name="role"><option value="staff" @selected(old('role') === 'staff')>Staff (operations)</option><option value="manager" @selected(old('role') === 'manager')>Onboarding manager</option><option value="officer" @selected(old('role') === 'officer')>Acquiring officer</option><option value="risk" @selected(old('role') === 'risk')>Risk officer</option><option value="accounts" @selected(old('role') === 'accounts')>Accounts manager</option></select></div>
            <div class="f"><label for="password">Password</label><input id="password" name="password" type="password" required autocomplete="new-password"></div>
            <div class="f"><label for="password_confirmation">Confirm password</label><input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"></div>
        </div>
        <button class="btn">Create account</button>
    </form>
</div>
@endsection
