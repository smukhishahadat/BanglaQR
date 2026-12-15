<?php

namespace App\Http\Controllers\MerchantPortal;

use Illuminate\Http\Request;
use Illuminate\View\View;

class SettlementController extends MerchantPortalController
{
    public function index(Request $request): View
    {
        $merchant = $this->merchant($request);

        return view('merchant.settlements', [
            'merchant' => $merchant,
            'settlements' => $merchant->settlements()->latest()->paginate(15),
            'unsettled' => (float) $merchant->transactions()->successful()->whereNull('settlement_id')->sum('net_amount'),
        ]);
    }
}
