<?php

namespace App\Http\Controllers\Customer;

use App\Services\CustomerPaymentService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class SecurityController extends PortalController
{
    public function index(Request $request, CustomerPaymentService $payments): View
    {
        $profile = $this->profile($request);

        return view('customer.security', [
            'profile' => $profile,
            'spent' => $payments->spentThisMonth($request->user()),
            'maxMonthly' => config('bangla_qr.customer.max_monthly_limit'),
        ]);
    }

    /** Changing limits needs the PIN once one is set, so a borrowed phone cannot lift them. */
    public function limits(Request $request, CustomerPaymentService $payments): RedirectResponse
    {
        $profile = $this->profile($request);
        $max = (int) config('bangla_qr.customer.max_monthly_limit');

        $data = $request->validate([
            'monthly_limit' => ['required', 'numeric', 'min:100', "max:{$max}"],
            'per_payment_limit' => ['required', 'numeric', 'min:100', 'lte:monthly_limit'],
            'pin' => [$profile->hasPin() ? 'required' : 'nullable', 'digits_between:4,6'],
        ], ['per_payment_limit.lte' => 'The per-payment limit cannot be higher than the monthly limit.']);

        if ($profile->hasPin()) {
            try {
                $payments->checkPin($request->user(), $data['pin']);
            } catch (DomainException $e) {
                return back()->withErrors(['pin' => $e->getMessage()]);
            }
        }

        $profile->update(['monthly_limit' => $data['monthly_limit'], 'per_payment_limit' => $data['per_payment_limit']]);

        return back()->with('status', 'Limits updated.');
    }

    public function pin(Request $request, CustomerPaymentService $payments): RedirectResponse
    {
        $profile = $this->profile($request);

        $data = $request->validate([
            'current_pin' => [$profile->hasPin() ? 'required' : 'nullable', 'digits_between:4,6'],
            'pin' => ['required', 'digits_between:4,6', 'confirmed'],
        ], ['pin.confirmed' => 'The two PINs do not match.']);

        if ($profile->hasPin()) {
            try {
                $payments->checkPin($request->user(), $data['current_pin']);
            } catch (DomainException $e) {
                return back()->withErrors(['current_pin' => $e->getMessage()]);
            }
        }

        $profile->update(['pin_hash' => Hash::make($data['pin']), 'pin_attempts' => 0, 'pin_locked_until' => null]);

        return back()->with('status', $profile->wasRecentlyCreated || ! $request->filled('current_pin') ? 'Payment PIN set.' : 'Payment PIN changed.');
    }

    public function pause(Request $request): RedirectResponse
    {
        $profile = $this->profile($request);
        $profile->update(['payments_paused' => ! $profile->payments_paused]);

        return back()->with('status', $profile->payments_paused ? 'Payments paused. Nothing can be paid until you resume.' : 'Payments resumed.');
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ]);

        $request->user()->update(['password' => $data['password']]);

        return back()->with('status', 'Password changed.');
    }
}
