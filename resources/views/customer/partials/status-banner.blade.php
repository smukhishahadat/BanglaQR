@if ($merchant->status === 'pending')
    <div class="flash warn"><b>Application under review.</b> You can complete your business and bank details while you wait. QR codes can be issued once we approve your account.</div>
@elseif ($merchant->status === 'rejected')
    <div class="flash bad"><b>Application rejected.</b> {{ $merchant->review_note }}</div>
@elseif ($merchant->status === 'suspended')
    <div class="flash bad"><b>Account suspended.</b> Payments are not being accepted. {{ $merchant->review_note }}</div>
@endif
