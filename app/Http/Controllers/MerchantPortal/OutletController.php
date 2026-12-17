<?php

namespace App\Http\Controllers\MerchantPortal;

use App\Models\Cashier;
use App\Models\Outlet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Outlets (branches) and the cashiers or counters at each. A QR code placed at a counter attributes its payments
 * to that outlet and cashier. Cashiers are records only: they do not sign in.
 */
class OutletController extends MerchantPortalController
{
    public function index(Request $request): View
    {
        $merchant = $this->merchant($request);

        return view('merchant.outlets.index', [
            'merchant' => $merchant,
            'outlets' => $merchant->outlets()->with('cashiers')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'address' => ['nullable', 'string', 'max:255']]);

        $this->merchant($request)->outlets()->create($data);

        return back()->with('status', 'Outlet added. Now add its cashiers or counters.');
    }

    public function update(Request $request, Outlet $outlet): RedirectResponse
    {
        $this->owns($request, $outlet);
        $outlet->update($request->validate(['name' => ['required', 'string', 'max:80'], 'address' => ['nullable', 'string', 'max:255']]));

        return back()->with('status', 'Outlet updated.');
    }

    public function toggle(Request $request, Outlet $outlet): RedirectResponse
    {
        $this->owns($request, $outlet);
        $outlet->update(['status' => $outlet->isActive() ? 'closed' : 'active']);

        if (! $outlet->isActive() && (int) $request->session()->get('merchant.outlet_id') === $outlet->id) {
            $request->session()->forget('merchant.outlet_id');
        }

        return back()->with('status', $outlet->isActive() ? "{$outlet->name} reopened." : "{$outlet->name} closed. Its history is kept.");
    }

    public function storeCashier(Request $request): RedirectResponse
    {
        $merchant = $this->merchant($request);

        $data = $request->validate([
            'outlet_id' => ['required', Rule::exists('outlets', 'id')->where('merchant_id', $merchant->id)->where('status', 'active')],
            'name' => ['required', 'string', 'max:80'],
            'counter' => ['required', 'string', 'max:40', Rule::unique('cashiers', 'counter')->where('outlet_id', $request->input('outlet_id'))],
            'phone' => ['nullable', 'string', 'max:20'],
        ], ['counter.unique' => 'That outlet already has a counter with this name.']);

        $merchant->cashiers()->create($data);

        return back()->with('status', 'Cashier added.');
    }

    public function toggleCashier(Request $request, Cashier $cashier): RedirectResponse
    {
        abort_unless($cashier->merchant_id === $this->merchant($request)->id, 404);
        $cashier->update(['is_active' => ! $cashier->is_active]);

        return back()->with('status', $cashier->is_active ? 'Cashier reactivated.' : 'Cashier deactivated.');
    }

    /** A cashier with payments or QR codes is deactivated instead, so history stays attributable. */
    public function destroyCashier(Request $request, Cashier $cashier): RedirectResponse
    {
        abort_unless($cashier->merchant_id === $this->merchant($request)->id, 404);

        if ($cashier->transactions()->exists() || \App\Models\QrCode::where('cashier_id', $cashier->id)->exists()) {
            $cashier->update(['is_active' => false]);

            return back()->with('status', 'This cashier has payments or QR codes, so they were deactivated rather than deleted.');
        }

        $cashier->delete();

        return back()->with('status', 'Cashier removed.');
    }

    /** The top-bar outlet picker. An empty value means all outlets. */
    public function switch(Request $request): RedirectResponse
    {
        $data = $request->validate(['outlet_id' => ['nullable', 'integer']]);

        if (empty($data['outlet_id'])) {
            $request->session()->forget('merchant.outlet_id');
        } else {
            $outlet = $this->merchant($request)->outlets()->where('status', 'active')->findOrFail($data['outlet_id']);
            $request->session()->put('merchant.outlet_id', $outlet->id);
        }

        return back();
    }

    private function owns(Request $request, Outlet $outlet): void
    {
        abort_unless($outlet->merchant_id === $this->merchant($request)->id, 404);
    }
}
