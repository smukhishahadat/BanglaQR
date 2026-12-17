<?php

namespace App\Http\Controllers\MerchantPortal;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\Outlet;
use Illuminate\Http\Request;

abstract class MerchantPortalController extends Controller
{
    protected function merchant(Request $request): Merchant
    {
        $merchant = $request->user()->merchant;
        abort_unless($merchant, 404, 'No merchant profile is linked to this account.');

        return $merchant;
    }

    /** The outlet picked in the top bar, or null for "All outlets". Always one of this merchant's own. */
    protected function outlet(Request $request): ?Outlet
    {
        $id = $request->session()->get('merchant.outlet_id');

        return $id ? $this->merchant($request)->outlets()->find($id) : null;
    }

    /** Limits a transactions or QR query to the selected outlet. Payments with no outlet only show under "All outlets". */
    protected function scoped($query, Request $request)
    {
        $outlet = $this->outlet($request);

        return $outlet ? $query->where('outlet_id', $outlet->id) : $query;
    }
}
