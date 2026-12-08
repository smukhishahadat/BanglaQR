<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TransactionController extends Controller
{
    private const FILTERS = ['q', 'status', 'channel', 'from', 'to', 'min'];

    public function index(Request $request): View
    {
        $query = Transaction::with('merchant')->filter($request->only(self::FILTERS));

        return view('backoffice.transactions.index', [
            'transactions' => (clone $query)->latest('paid_at')->paginate(20)->withQueryString(),
            'totals' => [
                'count' => (clone $query)->count(),
                'amount' => (float) (clone $query)->successful()->sum('amount'),
                'mdr' => (float) (clone $query)->successful()->sum('mdr_amount'),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = Transaction::with('merchant')->filter($request->only(self::FILTERS))->latest('paid_at');

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['PSP ref', 'Paid at', 'Merchant code', 'Merchant', 'Channel', 'Status', 'Amount', 'MDR', 'Net'], ',', '"', '');
            $query->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $t) {
                    fputcsv($out, [
                        $t->psp_ref, $t->paid_at?->format('Y-m-d H:i:s'), $t->merchant->merchant_code,
                        $t->merchant->business_name, $t->channel, $t->status, $t->amount, $t->mdr_amount, $t->net_amount,
                    ], ',', '"', '');
                }
            });
            fclose($out);
        }, 'transactions-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }
}
