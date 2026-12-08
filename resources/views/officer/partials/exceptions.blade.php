@php $threshold = config('bangla_qr.risk'); @endphp
<div class="card">
    <div class="card-h">
        <h2>Failure spikes</h2>
        <span class="small muted">≥ {{ $threshold['failure_rate_pct'] }}% failed with at least {{ $threshold['min_attempts'] }} attempts</span>
    </div>
    <div class="tw">
    <table>
        <thead><tr><th>Merchant</th><th>Status</th><th class="num">Attempts</th><th class="num">Failed</th><th>Failure rate</th><th class="num">Successful volume</th><th></th></tr></thead>
        <tbody>
        @forelse ($flagged as $r)
            <tr>
                <td><a href="{{ route('officer.merchants.show', $r->merchant) }}"><b>{{ $r->merchant->business_name }}</b></a><div class="small muted mono">{{ $r->merchant->merchant_code }}</div></td>
                <td><x-badge :status="$r->merchant->status" /></td>
                <td class="num">{{ $r->attempts }}</td>
                <td class="num">{{ $r->failed }}</td>
                <td><div class="meter"><span><i style="width: {{ min(100, $r->rate) }}%"></i></span><b>{{ $r->rate }}%</b></div></td>
                <td class="num">৳{{ number_format($r->volume, 2) }}</td>
                <td class="right"><a class="btn ghost sm" href="{{ route('officer.merchants.show', $r->merchant) }}">Review</a></td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">No merchants above the failure threshold.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</div>

<div class="card">
    <div class="card-h">
        <h2>High-value payments</h2>
        <span class="small muted">Successful payments of ৳{{ number_format($threshold['high_value']) }} or more</span>
    </div>
    <div class="tw">
    <table>
        <thead><tr><th>Paid at</th><th>Reference</th><th>Merchant</th><th>Channel</th><th>Payer</th><th class="num">Amount</th></tr></thead>
        <tbody>
        @forelse ($highValue as $t)
            <tr>
                <td class="small">{{ $t->paid_at?->format('d M, H:i') }}</td>
                <td class="mono">{{ $t->psp_ref }}</td>
                <td><a href="{{ route('officer.merchants.show', $t->merchant_id) }}">{{ $t->merchant->business_name }}</a></td>
                <td>{{ config('bangla_qr.channels')[$t->channel] ?? $t->channel }}</td>
                <td class="small">{{ $t->payer_account ? '•••'.substr($t->payer_account, -4) : '—' }}</td>
                <td class="num"><b>৳{{ number_format($t->amount, 2) }}</b></td>
            </tr>
        @empty
            <tr><td colspan="6" class="empty">No high-value payments in this window.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</div>
