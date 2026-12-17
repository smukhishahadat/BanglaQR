<?php

namespace App\Http\Controllers\MerchantPortal;

use Illuminate\Http\Request;
use Illuminate\View\View;

class TransactionController extends MerchantPortalController
{
    public function index(Request $request): View
    {
        $merchant = $this->merchant($request);
        $filters = $request->only(['q', 'status', 'channel', 'from', 'to']);
        unset($filters['q']); // merchant-name search is a back-office feature

        $query = $this->scoped($merchant->transactions()->filter($filters), $request)
            ->when($request->query('cashier'), fn ($q, $id) => $q->where('cashier_id', $id));

        return view('merchant.transactions', [
            'transactions' => (clone $query)->with('cashier:id,counter')->withSum(['refunds as refunded_sum' => fn ($q) => $q->where('status', '!=', 'rejected')], 'amount')->latest('paid_at')->paginate(20)->withQueryString(),
            'cashiers' => $merchant->cashiers()->orderBy('counter')->get(['id', 'counter']),
            'totals' => [
                'amount' => (float) (clone $query)->successful()->sum('amount'),
                'mdr' => (float) (clone $query)->successful()->sum('mdr_amount'),
                'net' => (float) (clone $query)->successful()->sum('net_amount'),
            ],
        ]);
    }
}
