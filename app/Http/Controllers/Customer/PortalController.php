<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\CustomerProfile;
use Illuminate\Http\Request;

abstract class PortalController extends Controller
{
    /** Every customer has a profile (limits, PIN, pause). It is created on first use for accounts that predate it. */
    protected function profile(Request $request): CustomerProfile
    {
        $user = $request->user();

        return $user->profile ?? $user->profile()->create([
            'monthly_limit' => config('bangla_qr.customer.default_monthly_limit'),
            'per_payment_limit' => config('bangla_qr.customer.default_per_payment_limit'),
        ]);
    }
}
