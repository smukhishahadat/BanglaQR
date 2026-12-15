<div class="tw"><table>
    <thead><tr><th>Date</th><th>Merchant</th><th>Reference</th><th>Paid from</th><th class="num">Amount</th><th>Status</th></tr></thead>
    <tbody>
    @forelse ($payments as $t)
        <tr>
            <td class="small" style="white-space:nowrap">{{ $t->paid_at?->format('j M, H:i') }}</td>
            <td>{{ $t->merchant->business_name }}</td>
            <td class="mono"><a href="{{ route('customer.payments.show', $t) }}" style="color:inherit">{{ $t->psp_ref }}</a></td>
            <td>{{ $t->paymentAccount?->label ?? '—' }}</td>
            <td class="num">৳{{ number_format($t->amount) }}</td>
            <td>@include('customer.partials.pay-status')</td>
        </tr>
    @empty
        <tr><td colspan="6" class="empty">No payments yet. <a href="{{ route('customer.pay.index') }}">Scan &amp; Pay</a> to make your first one.</td></tr>
    @endforelse
    </tbody>
</table></div>
