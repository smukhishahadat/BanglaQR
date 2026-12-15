<?php

namespace App\Http\Controllers\Customer;

use App\Models\Merchant;
use App\Models\QrCode;
use App\Services\CustomerPaymentService;
use App\Services\PayerQrResolver;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Scan & Pay: resolve a code, confirm with a PIN, pay from a linked account. */
class PayController extends PortalController
{
    public function index(Request $request): View
    {
        $profile = $this->profile($request);

        return view('customer.pay.index', [
            'hasAccount' => $request->user()->paymentAccounts()->where('status', 'active')->exists(),
            'hasPin' => $profile->hasPin(),
            'paused' => $profile->payments_paused,
        ]);
    }

    public function resolve(Request $request, PayerQrResolver $resolver): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:600']]);

        try {
            $target = $resolver->resolve($data['code']);
        } catch (DomainException $e) {
            return redirect()->route('customer.pay.index')->withErrors(['code' => $e->getMessage()])->withInput();
        }

        $request->session()->put('pay.target', ['merchant_id' => $target['merchant']->id, 'qr_id' => $target['qr']?->id, 'amount' => $target['amount']]);

        return redirect()->route('customer.pay.confirm');
    }

    /** Pay a saved merchant: no scan, the customer types the amount. */
    public function merchant(Request $request, Merchant $merchant): RedirectResponse
    {
        if (! $merchant->isApproved()) {
            return redirect()->route('customer.merchants.index')->withErrors(['merchant' => 'This merchant is not accepting payments right now.']);
        }

        $qr = $merchant->qrCodes()->where('type', QrCode::TYPE_STATIC)->where('status', QrCode::ACTIVE)->latest('id')->first();
        $request->session()->put('pay.target', ['merchant_id' => $merchant->id, 'qr_id' => $qr?->id, 'amount' => null]);

        return redirect()->route('customer.pay.confirm');
    }

    public function confirm(Request $request): View|RedirectResponse
    {
        $target = $request->session()->get('pay.target');
        if (! $target) {
            return redirect()->route('customer.pay.index');
        }

        $merchant = Merchant::findOrFail($target['merchant_id']);
        $qr = $target['qr_id'] ? QrCode::find($target['qr_id']) : null;
        $profile = $this->profile($request);
        $user = $request->user();

        $monthLeft = max(0, (float) $profile->monthly_limit - app(CustomerPaymentService::class)->spentThisMonth($user));

        return view('customer.pay.confirm', [
            'merchant' => $merchant,
            'qr' => $qr,
            'amount' => $target['amount'],
            'accounts' => $user->paymentAccounts()->where('status', 'active')->orderByDesc('is_default')->orderBy('id')->get(),
            'profile' => $profile,
            'monthLeft' => $monthLeft,
        ]);
    }

    public function store(Request $request, CustomerPaymentService $payments): RedirectResponse
    {
        $target = $request->session()->get('pay.target');
        if (! $target) {
            return redirect()->route('customer.pay.index');
        }

        $data = $request->validate([
            'account_id' => ['required', 'integer'],
            'amount' => [$target['amount'] === null ? 'required' : 'nullable', 'numeric', 'min:1', 'max:500000'],
            'pin' => ['required', 'digits_between:4,6'],
        ]);

        $user = $request->user();
        $merchant = Merchant::findOrFail($target['merchant_id']);
        $qr = $target['qr_id'] ? QrCode::find($target['qr_id']) : null;
        $account = $user->paymentAccounts()->findOrFail($data['account_id']);

        try {
            $txn = $payments->pay($user, $account, $merchant, $qr, (float) ($target['amount'] ?? $data['amount']), $data['pin']);
        } catch (DomainException $e) {
            return back()->withErrors(['pay' => $e->getMessage()])->withInput($request->except('pin'));
        }

        $request->session()->forget('pay.target');

        return redirect()->route('customer.payments.show', $txn)->with('status', 'Payment sent.');
    }
}
