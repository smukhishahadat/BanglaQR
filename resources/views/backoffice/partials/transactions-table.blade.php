<div class="tw">
<table>
    <thead><tr><th>Paid at</th><th>Reference</th><th>Merchant</th><th>Channel</th><th>Status</th><th class="num">Amount</th><th class="num">MDR</th><th class="num">Net</th></tr></thead>
    <tbody>
    @forelse ($transactions as $t)
        <tr>
            <td class="small">{{ $t->paid_at?->format('d M, H:i') }}</td>
            <td class="mono">{{ $t->psp_ref }}</td>
            <td><a href="{{ route($role.'.merchants.show', $t->merchant_id) }}">{{ $t->merchant->business_name }}</a></td>
            <td>{{ config('bangla_qr.channels')[$t->channel] ?? $t->channel }}</td>
            <td><x-badge :status="$t->status" /></td>
            <td class="num">৳{{ number_format($t->amount, 2) }}</td>
            <td class="num">৳{{ number_format($t->mdr_amount, 2) }}</td>
            <td class="num">৳{{ number_format($t->net_amount, 2) }}</td>
        </tr>
    @empty
        <tr><td colspan="8" class="empty">No transactions yet.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
