<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Bangla QR Acquiring</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div class="guest">
    <section class="guest-art">
        <div class="brand"><div class="mark"><i></i></div><div><b>বাংলা QR</b><small>Merchant acquiring</small></div></div>
        <div>
            <h1>এক QR-এ সব পেমেন্ট।</h1>
            <p>Accept bKash, Nagad, Rocket, Upay and bank-app payments from one Bangla QR code, and get settled to your bank account.</p>
        </div>
        <small style="color:var(--ink-soft);position:relative;z-index:1">Interoperable QR payments for Bangladesh</small>
    </section>
    <section class="guest-form">
        @if ($errors->any())
            <div class="flash bad" role="alert"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif
        @yield('content')
    </section>
</div>
</body>
</html>
