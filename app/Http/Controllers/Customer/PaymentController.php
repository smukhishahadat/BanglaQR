<?php

namespace App\Http\Controllers\Customer;

use App\Models\Dispute;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentController extends PortalController
{
    public function index(Request $request): View
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'status' => ['nullable', 'in:success,failed,dispute']]);

        $status = $request->query('status');
        $term = trim((string) $request->query('q'));

        $payments = $this->mine($request)->with(['merchant:id,business_name,merchant_code', 'paymentAccount', 'disputes'])
            ->when($request->query('month'), fn ($q, $m) => $q->whereBetween('paid_at', [Carbon::parse($m.'-01')->startOfMonth(), Carbon::parse($m.'-01')->endOfMonth()]))
            ->when(in_array($status, ['success', 'failed'], true), fn ($q) => $q->where('status', $status))
            ->when($status === 'dispute', fn ($q) => $q->whereHas('disputes', fn ($d) => $d->whereIn('status', Dispute::ACTIVE)))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('psp_ref', 'like', "%{$term}%")->orWhereHas('merchant', fn ($m) => $m->where('business_name', 'like', "%{$term}%"))))
            ->latest('paid_at')->paginate(15)->withQueryString();

        return view('customer.payments.index', ['payments' => $payments]);
    }

    public function show(Request $request, Transaction $transaction): View
    {
        abort_unless((int) $transaction->customer_id === $request->user()->id, 404);

        $transaction->load(['merchant', 'qrCode', 'paymentAccount', 'disputes']);
        $window = (int) config('bangla_qr.customer.dispute_window_days');

        return view('customer.payments.show', [
            'payment' => $transaction,
            'canDispute' => $transaction->status === Transaction::SUCCESS
                && $transaction->paid_at?->gte(now()->subDays($window))
                && ! $transaction->disputes->contains(fn ($d) => $d->isActive()),
            'saved' => $request->user()->savedMerchants()->whereKey($transaction->merchant_id)->exists(),
        ]);
    }

    public function statement(Request $request): View
    {
        [$month, $rows] = $this->statementRows($request);

        return view('customer.payments.statement', [
            'month' => $month,
            'rows' => $rows,
            'total' => (float) $rows->where('status', 'success')->sum('amount'),
            'months' => collect(range(0, 11))->map(fn ($i) => now()->startOfMonth()->subMonths($i)),
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        [$month, $rows] = $this->statementRows($request);
        $user = $request->user();

        return response()->streamDownload(function () use ($rows, $user, $month) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Statement', $month->format('F Y'), $user->name, $user->maskedPhone()], ',', '"', '');
            fputcsv($out, ['Date', 'Merchant', 'Reference', 'Paid from', 'Amount (BDT)', 'Status'], ',', '"', '');
            foreach ($rows as $t) {
                fputcsv($out, [$t->paid_at?->format('Y-m-d H:i'), $t->merchant->business_name, $t->psp_ref, $t->paymentAccount?->label ?? '—', $t->amount, $t->status], ',', '"', '');
            }
            fclose($out);
        }, 'statement-'.$month->format('Y-m').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function mine(Request $request)
    {
        return Transaction::where('customer_id', $request->user()->id);
    }

    private function statementRows(Request $request): array
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = Carbon::parse(($request->query('month') ?: now()->format('Y-m')).'-01')->startOfMonth();

        $rows = $this->mine($request)->with(['merchant:id,business_name', 'paymentAccount'])
            ->whereBetween('paid_at', [$month, $month->copy()->endOfMonth()])->orderBy('paid_at')->get();

        return [$month, $rows];
    }
}
