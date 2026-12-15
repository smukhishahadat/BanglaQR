<?php

namespace App\Http\Controllers\Customer;

use App\Models\Merchant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SavedMerchantController extends PortalController
{
    public function index(Request $request): View
    {
        return view('customer.merchants', [
            'merchants' => $request->user()->savedMerchants()->orderBy('business_name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['merchant_id' => ['required', 'integer', 'exists:merchants,id']]);

        $request->user()->savedMerchants()->syncWithoutDetaching([$data['merchant_id']]);

        return back()->with('status', 'Saved. Find it under Saved Merchants.');
    }

    public function destroy(Request $request, Merchant $merchant): RedirectResponse
    {
        $request->user()->savedMerchants()->detach($merchant->id);

        return back()->with('status', 'Removed from saved merchants.');
    }
}
