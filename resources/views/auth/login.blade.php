@extends('layouts.guest')
@section('title', 'Sign in')
@section('content')
    <h2>Sign in</h2>
    <p class="muted" style="margin:0 0 22px">Administrators, staff and merchants use the same door.</p>
    <form method="post" action="{{ route('login') }}">
        @csrf
        <div class="f"><label for="email">Email</label><input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username"></div>
        <div class="f"><label for="password">Password</label><input id="password" name="password" type="password" required autocomplete="current-password"></div>
        <div class="row" style="margin-bottom:18px">
            <label style="font-weight:400;margin:0;display:flex;gap:8px;align-items:center"><input type="checkbox" name="remember" value="1" style="width:auto"> Keep me signed in</label>
        </div>
        <button class="btn" style="width:100%">Sign in</button>
    </form>
    <p style="margin-top:18px">New here? <a href="{{ route('register.customer') }}">Create a customer account</a> · Own a business? <a href="{{ route('register') }}">Apply as a merchant</a></p>
    @if (app()->environment('local'))
        <div class="demo">Demo logins (password <code>password</code>): <code>admin@bangla-qr.test</code> · <code>staff@bangla-qr.test</code> · <code>merchant@bangla-qr.test</code> · <code>acquiring@bangla-qr.test</code> · <code>customer@bangla-qr.test</code></div>
    @endif
@endsection
