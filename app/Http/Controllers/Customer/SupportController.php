<?php

namespace App\Http\Controllers\Customer;

use Illuminate\View\View;

class SupportController extends PortalController
{
    public function index(): View
    {
        return view('customer.support', ['support' => config('bangla_qr.support')]);
    }
}
