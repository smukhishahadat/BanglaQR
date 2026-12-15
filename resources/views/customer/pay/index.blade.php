@extends('layouts.app')
@section('title', 'Scan & Pay')
@section('content')
<div class="head"><div><h1>Scan &amp; Pay</h1><p>Pay any merchant that shows a BanglaQR code.</p></div></div>
@if (! $hasAccount || ! $hasPin || $paused)
    <div class="flash warn">
        @if ($paused) <b>Payments are paused.</b> <a href="{{ route('customer.security.index') }}">Resume them</a> to pay. @endif
        @if (! $hasAccount) You need a verified account: <a href="{{ route('customer.accounts.index') }}">link one</a>. @endif
        @if (! $hasPin) You need a payment PIN: <a href="{{ route('customer.security.index') }}">set it</a>. @endif
    </div>
@endif
<div class="grid g2">
    <div class="card scan">
        <div class="viewfinder" id="viewfinder"><video id="cam" playsinline muted></video></div>
        <p class="hint muted" id="scan-msg">Point your camera at a BanglaQR code</p>
        <div class="row" style="justify-content:center;margin-bottom:14px">
            <button type="button" class="btn" id="start-cam">Start camera</button>
            <label class="btn ghost" style="margin:0;cursor:pointer">Upload QR image<input type="file" id="qr-file" accept="image/*" hidden></label>
        </div>
        @include('customer.partials.scan-form', ['withButton' => true])
    </div>
    <div class="card">
        <h2>What you can scan</h2>
        <ul class="muted" style="padding-left:18px;margin:0">
            <li>A merchant's <b>static</b> QR: you enter the amount.</li>
            <li>A <b>bill</b> QR: the amount is fixed. It can be paid once.</li>
            <li>Or type the <b>QR ID</b> printed under the code, like <span class="mono">BQR-0012841</span>.</li>
        </ul>
        <p class="small muted">Camera scanning needs a browser that supports it (recent Chrome, Edge or Safari). If yours does not, upload a photo of the code or type the ID.</p>
        <a class="btn ghost" href="{{ route('customer.merchants.index') }}">Pay a saved merchant</a>
    </div>
</div>
@push('scripts')
<script>
(() => {
    const form = document.getElementById('scan-form'), input = document.getElementById('code'), video = document.getElementById('cam'),
          box = document.getElementById('viewfinder'), msg = document.getElementById('scan-msg');
    const supported = 'BarcodeDetector' in window;
    let stream = null, timer = null;
    const stop = () => { clearInterval(timer); stream?.getTracks().forEach(t => t.stop()); box.classList.remove('live'); };
    const found = (value) => { stop(); input.value = value; form.submit(); };
    document.getElementById('start-cam').addEventListener('click', async () => {
        if (!supported || !navigator.mediaDevices) { msg.textContent = 'This browser cannot scan with the camera. Upload a photo or enter the QR ID.'; return; }
        try {
            stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            video.srcObject = stream; await video.play(); box.classList.add('live'); msg.textContent = 'Hold the code inside the frame';
            const detector = new BarcodeDetector({ formats: ['qr_code'] });
            timer = setInterval(async () => { try { const r = await detector.detect(video); if (r.length) found(r[0].rawValue); } catch (e) {} }, 400);
        } catch (e) { msg.textContent = 'Camera access was blocked. Upload a photo or enter the QR ID.'; }
    });
    document.getElementById('qr-file').addEventListener('change', async (e) => {
        if (!supported) { msg.textContent = 'This browser cannot read QR images. Enter the QR ID instead.'; return; }
        try {
            const r = await new BarcodeDetector({ formats: ['qr_code'] }).detect(await createImageBitmap(e.target.files[0]));
            r.length ? found(r[0].rawValue) : (msg.textContent = 'No QR code found in that image.');
        } catch (err) { msg.textContent = 'Could not read that image.'; }
    });
})();
</script>
@endpush
@endsection
