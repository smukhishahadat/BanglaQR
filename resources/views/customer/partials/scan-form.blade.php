<form method="post" action="{{ route('customer.pay.resolve') }}" id="scan-form">
    @csrf
    <label for="code">Or enter QR ID</label>
    <input id="code" name="code" value="{{ old('code') }}" placeholder="BQR-00…" autocomplete="off" autocapitalize="characters" required>
    @error('code')<div class="err">{{ $message }}</div>@enderror
    @isset($withButton) <button class="btn" style="width:100%;margin-top:10px">Continue</button> @endisset
</form>
