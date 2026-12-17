@extends('layouts.app')
@section('title', 'Support')
@section('content')
<div class="head"><div><h1>Support</h1><p>Answers to common questions, and how to reach us.</p></div></div>
<div class="grid g2">
    <div class="card faq"><h2>Common questions</h2>
        <details><summary>When do I get paid?</summary><p>Our team batches your successful payments into a settlement, which is approved and then paid to the bank account in Profile &amp; KYC. You can see each batch, and what was deducted, under Settlements.</p></details>
        <details><summary>What are the fees?</summary><p>A percentage (MDR) is deducted from each successful payment. Your rate is on your Profile &amp; KYC page, and fees are shown in every settlement.</p></details>
        <details><summary>How do I refund a customer?</summary><p>Choose <b>Request refund</b>, find the payment by its reference, and send the request. Once approved, the amount is deducted from your next settlement.</p></details>
        <details><summary>How do I see which counter collected a payment?</summary><p>Add your outlets and counters under Outlets &amp; Cashiers, then create a separate QR for each counter. Payments on that QR are credited to the counter.</p></details>
        <details><summary>My QR code is damaged or was lost</summary><p>Create a new one under My QR Codes, then disable the old one so it can't be used.</p></details>
    </div>
    <div class="card"><h2>Contact us</h2>
        @if ($support['phone'] || $support['email'])
            <dl class="kv">@if ($support['phone'])<dt>Phone</dt><dd>{{ $support['phone'] }}</dd>@endif @if ($support['email'])<dt>Email</dt><dd>{{ $support['email'] }}</dd>@endif @if ($support['hours'])<dt>Hours</dt><dd>{{ $support['hours'] }}</dd>@endif</dl>
        @else
            <p class="muted">Contact details have not been set up yet.</p>
        @endif
    </div>
</div>
@endsection
