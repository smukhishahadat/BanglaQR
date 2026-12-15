<?php

namespace App\Http\Controllers\MerchantPortal;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use Illuminate\Http\Request;

abstract class MerchantPortalController extends Controller
{
    protected function merchant(Request $request): Merchant
    {
        $merchant = $request->user()->merchant;
        abort_unless($merchant, 404, 'No merchant profile is linked to this account.');

        return $merchant;
    }
}
