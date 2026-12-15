@extends('layouts.app')
@section('title', 'Support')
@section('content')
<div class="head"><div><h1>Support</h1><p>Answers to common questions, and how to reach us.</p></div></div>
<div class="grid g2">
    <div class="card faq"><h2>Common questions</h2>
        <details><summary>How do I pay?</summary><p>Open Scan &amp; Pay, point your camera at the merchant's BanglaQR (or type the QR ID under it), enter the amount if asked, choose an account and confirm with your PIN.</p></details>
        <details><summary>Why can't I pay from my new account?</summary><p>New accounts must be verified with a one-time code first. Open Linked Accounts and enter the code for that account.</p></details>
        <details><summary>I was charged the wrong amount or twice</summary><p>Open the payment in Payment History and choose <b>Report a problem</b>. We review it and, if it is upheld, a refund is sent to you.</p></details>
        <details><summary>How do limits work?</summary><p>You set a monthly limit and a per-payment limit under Limits &amp; Security. A payment that would go over either one is refused.</p></details>
        <details><summary>I lost my phone</summary><p>Sign in from another device and choose <b>Pause payments</b> under Limits &amp; Security, then change your password.</p></details>
    </div>
    <div class="card"><h2>Contact us</h2>
        @if ($support['phone'] || $support['email'])
            <dl class="kv">@if ($support['phone'])<dt>Phone</dt><dd>{{ $support['phone'] }}</dd>@endif @if ($support['email'])<dt>Email</dt><dd>{{ $support['email'] }}</dd>@endif @if ($support['hours'])<dt>Hours</dt><dd>{{ $support['hours'] }}</dd>@endif</dl>
        @else
            <p class="muted">Contact details have not been set up yet. For a problem with a payment, use <a href="{{ route('customer.disputes.index') }}">Disputes</a>.</p>
        @endif
    </div>
</div>
@endsection
