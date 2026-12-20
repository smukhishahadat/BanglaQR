@extends('layouts.app')
@section('title', 'My Dashboard')
@section('content')
<div class="head">
    <div><h1>Acquiring Officer Panel</h1><p>Merchant onboarding, KYC and QR issuance · {{ $profile->location() }}</p></div>
    <div class="row">
        <a class="btn ghost" href="{{ route('officer.applications.bulk') }}">Bulk upload</a>
        <a class="btn" href="{{ route('officer.onboarding.create') }}">+ New merchant application</a>
    </div>
</div>

<div class="stats five">
    <div class="stat"><span>Applications this month</span><b>{{ $now['applications'] }}</b>
        <small class="{{ $diff > 0 ? 'up' : ($diff < 0 ? 'down' : '') }}">{{ $diff === 0 ? 'Same as last month' : ($diff > 0 ? '+' : '−').abs($diff).' vs last month' }}</small></div>
    <div class="stat"><span>Approved</span><b>{{ $now['approvals'] }}</b><small>{{ $now['rate'] }}% approval rate</small></div>
    <div class="stat"><span>Pending KYC</span><b>{{ $kyc['count'] }}</b><small class="{{ $kyc['stale'] ? 'warn' : '' }}">{{ $kyc['stale'] ? $kyc['stale'].' older than '.config('bangla_qr.officer.stale_days').' days' : 'None older than '.config('bangla_qr.officer.stale_days').' days' }}</small></div>
    <div class="stat"><span>QR codes issued</span><b>{{ $now['qr'] }}</b><small class="{{ $weekQr ? 'up' : '' }}">{{ $weekQr ? '+'.$weekQr.' this week' : 'None this week' }}</small></div>
    <div class="stat"><span>Monthly target</span><b>{{ $now['progress'] !== null ? $now['progress'].'%' : '—' }}</b>
        <div class="progress"><i style="width: {{ $now['progress'] ?? 0 }}%"></i></div>
        <small style="margin-top:6px">{{ $now['target'] ? $now['approvals'].' of '.$now['target'].' approvals' : 'No target set' }}</small></div>
</div>

<div class="card">
    <h2>Onboarding pipeline</h2>
    <div class="pipe">
        @foreach ([['submitted', 'Submitted'], ['doc_check', 'Document check'], ['field_visit', 'Field verification'], ['with_manager', 'With manager'], ['approved', 'Approved'], ['qr_issued', 'QR issued']] as [$key, $label])
            <a href="{{ route('officer.onboarding.index', ['stage' => $key]) }}" class="{{ $key === 'qr_issued' ? 'hot' : '' }}"><span>{{ $label }}</span><b>{{ $stages[$key] }}</b></a>
        @endforeach
    </div>
</div>

<div class="dash">
    <div class="card">
        <div class="card-h"><h2>Merchant applications</h2><a class="small" href="{{ route('officer.onboarding.index') }}">View all</a></div>
        <div class="tw"><table>
            <thead><tr><th>Application</th><th>Merchant</th><th>Category</th><th>Stage</th><th>KYC</th><th>Action</th></tr></thead>
            <tbody>
            @forelse ($applications as $m)
                @php $stage = $m->stage(); @endphp
                <tr>
                    <td class="mono">{{ $m->applicationNo() }}</td>
                    <td><a href="{{ route('officer.onboarding.show', $m) }}" style="color:inherit">{{ $m->business_name }}</a></td>
                    <td>{{ $m->business_type }}</td>
                    <td>@include('officer.partials.stage')</td>
                    <td>{{ $m->kycLabel() }}</td>
                    <td>
                        @if ($stage === 'approved') <a href="{{ route('officer.qr.index') }}"><b>Issue QR</b></a>
                        @elseif ($stage === 'qr_issued') <a href="{{ route('officer.onboarding.show', $m) }}"><b>View</b></a>
                        @elseif ($stage === 'rejected')
                            <form method="post" action="{{ route('officer.applications.reopen', $m) }}">@csrf<button class="linkbtn">Reopen</button></form>
                        @else <a href="{{ route('officer.onboarding.show', $m) }}"><b>Review</b></a> @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty">No applications yet. Start one with the form on the right.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>

    <div class="card">
        <h2>Quick application</h2>
        <form method="post" action="{{ route('officer.applications.quick') }}">
            @csrf
            <div class="f"><label for="business_name">Merchant name</label><input id="business_name" name="business_name" value="{{ old('business_name') }}" placeholder="e.g. Khulna Sweets" required></div>
            <div class="f"><label for="mcc">Business category</label>
                <select id="mcc" name="mcc">@foreach (config('bangla_qr.mcc') as $code => $label)<option value="{{ $code }}" @selected(old('mcc') === (string) $code)>{{ $label }}</option>@endforeach</select></div>
            <div class="f"><label for="phone">Owner phone</label><input id="phone" name="phone" value="{{ old('phone') }}" placeholder="01XXXXXXXXX" inputmode="numeric" required></div>
            <button class="btn" style="width:100%">Save &amp; continue to KYC</button>
        </form>
    </div>
</div>

<div class="card">
    <h2>Today's tasks</h2>
    <ul class="alerts">
        @forelse ($tasks as [$tone, $text, $url])
            <li><span class="dot {{ $tone === 'ok' ? '' : $tone }}"></span><a href="{{ $url }}">{{ $text }}</a></li>
        @empty
            <li><span class="dot"></span><span class="muted">Nothing needs doing right now.</span></li>
        @endforelse
    </ul>
</div>
@endsection
