@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
<div class="head">
    <div><h1>Welcome back</h1><p>Your QR collections at a glance · {{ $outlet?->name ?? 'All outlets' }}</p></div>
    <div class="row">
        <a class="btn ghost" href="{{ route('merchant.reports.export', ['from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()]) }}">Download statement</a>
        <a class="btn" href="{{ route('merchant.refunds.create') }}">Request refund</a>
    </div>
</div>
@include('merchant.partials.status-banner')

<div class="stats four">
    <div class="stat"><span>Today's collection</span><b>৳{{ number_format($today) }}</b><small class="{{ $delta[1] }}">{{ $delta[0] }}</small></div>
    <div class="stat"><span>Payments received</span><b>{{ number_format($count) }}</b><small>Avg ৳{{ number_format($avg) }}</small></div>
    <div class="stat"><span>Next settlement</span><b>৳{{ number_format($summary['gross']) }}</b>
        <small>{{ $schedule ?: ($inFlight ? $inFlight.' batch'.($inFlight === 1 ? '' : 'es').' being processed' : 'Not scheduled yet') }}</small></div>
    <div class="stat"><span>Refunds this week</span><b>{{ $refundsWeek }}</b><small class="{{ $refundsAwaiting ? 'warn' : '' }}">{{ $refundsAwaiting ? $refundsAwaiting.' awaiting approval' : 'None awaiting approval' }}</small></div>
</div>

<div class="dash">
    <div class="card">
        <h2>Sales today by hour</h2>
        <div class="chart peak" role="img" aria-label="Successful sales for each hour today">
            @foreach ($series as $h)
                <div class="cbar {{ $h['hour'] === $peak ? 'top' : '' }}" title="{{ $h['label'] }}: ৳{{ number_format($h['total'], 2) }}">
                    <div class="cb"><i style="height: {{ $h['total'] > 0 ? max(3, round($h['total'] / $max * 100)) : 2 }}%"></i></div>
                    <span>{{ $h['label'] }}</span>
                </div>
            @endforeach
        </div>
    </div>

    <div class="card qrp">
        <h2 style="text-align:left">My shop QR</h2>
        @if ($qr)
            <div class="qrbox">{!! $qrSvg !!}</div>
            <b>{{ $qr->displayId() }}</b>
            <div class="sub">Static QR · {{ ucfirst($qr->displayStatus()) }}@if ($qr->cashier) · {{ $qr->cashier->counter }}@endif</div>
            <div class="btns3">
                <a class="btn ghost" href="{{ route('merchant.qr.download', $qr) }}">Download</a>
                <button type="button" class="btn ghost" id="share-qr" data-url="{{ route('merchant.qr.download', $qr) }}" data-name="{{ $qr->displayId() }}.svg"
                    data-title="{{ $merchant->business_name }} · {{ $qr->displayId() }}" data-payload="{{ $qr->payload }}">Share</button>
                <a class="btn" href="{{ route('merchant.qr.show', [$qr, 'print' => 1]) }}" target="_blank" rel="noopener">Print</a>
            </div>
        @else
            <div class="empty">No static QR yet.@if ($merchant->isApproved()) <a href="{{ route('merchant.qr.create') }}">Create one</a>.@else It appears here once your account is approved.@endif</div>
        @endif
    </div>
</div>

<div class="dash">
    <div class="card">
        <div class="card-h"><h2>Recent payments</h2><a class="small" href="{{ route('merchant.transactions.index') }}">View all</a></div>
        <div class="tw"><table>
            <thead><tr><th>Time</th><th>Reference</th><th>Payer</th><th>Cashier</th><th class="num">Amount</th><th>Status</th></tr></thead>
            <tbody>
            @forelse ($recent as $t)
                <tr>
                    <td class="small" style="white-space:nowrap">{{ $t->paid_at?->format($t->paid_at->isToday() ? 'H:i' : 'j M, H:i') }}</td>
                    <td class="mono">{{ $t->psp_ref }}</td>
                    <td>{{ \App\Support\Mask::payer($t->payer_account) }}</td>
                    <td>{{ $t->cashier?->counter ?? '—' }}</td>
                    <td class="num">৳{{ number_format($t->amount) }}</td>
                    <td><x-badge :status="$t->status" /></td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty">No payments yet. Put your QR at the counter and they will show up here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>

    <div class="card">
        <h2>Settlement summary</h2>
        <div class="sumrow"><span>Gross collection</span><b class="neg">৳{{ number_format($summary['gross']) }}</b></div>
        <div class="sumrow"><span>Fees</span><b class="neg">−৳{{ number_format($summary['fees']) }}</b></div>
        <div class="sumrow"><span>Refunds</span><b class="neg">−৳{{ number_format($summary['refunds']) }}</b></div>
        <div class="sumrow net"><span>Net payout</span><b>{{ $summary['net'] < 0 ? '−' : '' }}৳{{ number_format(abs($summary['net'])) }}</b></div>
        <p class="small muted" style="margin:10px 0 0">
            @if ($accountEnd) Paid to account ending ••{{ $accountEnd }}
            @else <a href="{{ route('merchant.profile.edit') }}">Add a bank account</a> to be paid. @endif
            @if ($summary['net'] < 0)<br>Refunds are more than this collection, so the difference is carried to the next batch.@endif
        </p>
    </div>
</div>

@push('scripts')
<script>
document.getElementById('share-qr')?.addEventListener('click', async (e) => {
    const b = e.currentTarget, text = b.dataset.payload, title = b.dataset.title;
    try {
        if (navigator.canShare) {
            const blob = await (await fetch(b.dataset.url, { credentials: 'same-origin' })).blob();
            const file = new File([blob], b.dataset.name, { type: 'image/svg+xml' });
            if (navigator.canShare({ files: [file] })) { await navigator.share({ files: [file], title }); return; }
        }
        if (navigator.share) { await navigator.share({ title, text }); return; }
        await navigator.clipboard.writeText(text); b.textContent = 'Copied';
    } catch (err) {
        if (err.name !== 'AbortError') { try { await navigator.clipboard.writeText(text); b.textContent = 'Copied'; } catch (_) {} }
    }
});
</script>
@endpush
@endsection
