<?php

namespace App\Http\Controllers\MerchantPortal;

use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends MerchantPortalController
{
    public function index(Request $request): View
    {
        $m = $this->merchant($request);
        $ok = fn () => $m->transactions()->successful();

        return view('merchant.dashboard', [
            'merchant' => $m,
            'stats' => [
                'today' => (float) $ok()->where('paid_at', '>=', now()->startOfDay())->sum('amount'),
                'month' => (float) $ok()->where('paid_at', '>=', now()->startOfMonth())->sum('amount'),
                'count' => $ok()->where('paid_at', '>=', now()->startOfMonth())->count(),
                'unsettled' => (float) $ok()->whereNull('settlement_id')->sum('net_amount'),
                'settled' => (float) $m->settlements()->where('status', 'paid')->sum('net_amount'),
            ],
            'recent' => $m->transactions()->latest('paid_at')->take(8)->get(),
            'qrCount' => $m->qrCodes()->count(),
        ]);
    }
}
