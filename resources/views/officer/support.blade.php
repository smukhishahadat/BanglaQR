@extends('layouts.app')
@section('title', 'Support')
@section('content')
<div class="head"><div><h1>Support</h1><p>Help with applications, KYC and QR issuance.</p></div></div>
<div class="grid g2">
    <div class="card faq"><h2>Common questions</h2>
        <details><summary>What does each stage mean?</summary><p>Submitted: lodged, nothing collected. Doc check: some documents collected. Field visit: documents are complete, premises not yet verified. With manager: submitted and awaiting a decision. Approved, then QR issued once you issue the first QR.</p></details>
        <details><summary>Why can't I submit an application?</summary><p>All required details must be filled in, every document collected, the field verification recorded, and a real owner email and password set (quick applications start without one).</p></details>
        <details><summary>The manager sent it back</summary><p>Read the manager's note on the application, fix what they asked for, then resubmit. KYC checks restart after resubmission.</p></details>
        <details><summary>A merchant was rejected</summary><p>If the problem can be fixed, use <b>Reopen</b>. It becomes a draft you can correct and submit again for a fresh decision.</p></details>
        <details><summary>How is my commission worked out?</summary><p>See Targets &amp; Commission: a rate per approved merchant plus a rate per QR you issue, set by an administrator.</p></details>
    </div>
    <div class="card"><h2>Contact us</h2>
        @if ($support['phone'] || $support['email'])
            <dl class="kv">@if ($support['phone'])<dt>Phone</dt><dd>{{ $support['phone'] }}</dd>@endif @if ($support['email'])<dt>Email</dt><dd>{{ $support['email'] }}</dd>@endif @if ($support['hours'])<dt>Hours</dt><dd>{{ $support['hours'] }}</dd>@endif</dl>
        @else <p class="muted">Contact details have not been set up yet.</p> @endif
    </div>
</div>
@endsection
