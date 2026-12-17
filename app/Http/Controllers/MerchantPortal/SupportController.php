<?php

namespace App\Http\Controllers\MerchantPortal;

use Illuminate\View\View;

class SupportController extends MerchantPortalController
{
    public function index(): View
    {
        return view('merchant.support', ['support' => config('bangla_qr.support')]);
    }
}
