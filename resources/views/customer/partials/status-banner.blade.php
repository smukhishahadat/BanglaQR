@if ($merchant->status === 'pending')
    <div class="flash warn"><b>Application under review.</b> You can complete your business and bank details while you wait. QR codes can be issued once we approve your account.</div>
@elseif ($merchant->status === 'info_requested')
    <div class="flash warn"><b>We need more information.</b> {{ $merchant->review_note }}<div class="small" style="margin-top:4px">Update your <a href="{{ route('customer.profile.edit') }}">business profile</a> and save to send it back for review.</div></div>
@elseif ($merchant->status === 'rejected')
    <div class="flash bad"><b>Application rejected.</b> {{ $merchant->review_note }}</div>
@elseif ($merchant->status === 'suspended')
    <div class="flash bad"><b>Account suspended.</b> Payments are not being accepted. {{ $merchant->review_note }}</div>
@endif
