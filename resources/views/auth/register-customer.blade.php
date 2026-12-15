@extends('layouts.guest')
@section('title', 'Create a customer account')
@section('content')
    <h2>Create a customer account</h2>
    <p class="muted" style="margin:0 0 20px">Pay any BanglaQR merchant from your wallet or bank account.</p>
    <form method="post" action="{{ route('register.customer') }}">
        @csrf
        <div class="fgrid">
            <div class="f"><label for="name">Full name</label><input id="name" name="name" value="{{ old('name') }}" required></div>
            <div class="f"><label for="phone">Mobile number</label><input id="phone" name="phone" value="{{ old('phone') }}" placeholder="01XXXXXXXXX" required></div>
            <div class="f"><label for="email">Email</label><input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username"></div>
            <div class="f"></div>
            <div class="f"><label for="password">Password</label><input id="password" name="password" type="password" required autocomplete="new-password"><div class="hint">At least 8 characters.</div></div>
            <div class="f"><label for="password_confirmation">Confirm password</label><input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"></div>
        </div>
        <button class="btn">Create account</button>
        <a href="{{ route('login') }}" class="btn ghost" style="margin-left:6px">I already have an account</a>
    </form>
@endsection
