<?php

namespace App\Http\Controllers\Customer;

use App\Models\PaymentAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Linked wallets and bank accounts. Only the last four digits are stored. A new account must be verified with a
 * one-time code before it can be paid from. Until an SMS / issuer integration exists, "demo verification" shows the code on screen.
 */
class AccountController extends PortalController
{
    public function index(Request $request): View
    {
        return view('customer.accounts.index', [
            'accounts' => $request->user()->paymentAccounts()->orderByDesc('is_default')->orderBy('id')->get(),
            'wallets' => config('bangla_qr.customer.wallets'),
            'demo' => config('bangla_qr.customer.demo_verification'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'type' => ['required', Rule::in([PaymentAccount::WALLET, PaymentAccount::BANK])],
            'provider' => ['required', 'string', 'max:60'],
            'holder_name' => ['required', 'string', 'max:100'],
            'number' => ['required', 'regex:/^[0-9][0-9 \-]{5,24}$/'],
        ], ['number.regex' => 'Enter the account or wallet number using digits only.']);

        $wallets = config('bangla_qr.customer.wallets');
        $wallet = $data['type'] === PaymentAccount::WALLET;

        if ($wallet && ! array_key_exists($data['provider'], $wallets)) {
            return back()->withErrors(['provider' => 'Choose a wallet provider from the list.'])->withInput();
        }
        if ($user->paymentAccounts()->count() >= (int) config('bangla_qr.customer.max_accounts')) {
            return back()->withErrors(['number' => 'You can link up to '.config('bangla_qr.customer.max_accounts').' accounts. Remove one first.'])->withInput();
        }

        $last4 = substr(preg_replace('/\D/', '', $data['number']), -4);
        $providerName = $wallet ? $wallets[$data['provider']] : $data['provider'];

        if ($user->paymentAccounts()->where('provider', $providerName)->where('last4', $last4)->exists()) {
            return back()->withErrors(['number' => 'That account is already linked.'])->withInput();
        }

        $sameType = $user->paymentAccounts()->where('type', $data['type'])->count();
        $account = $user->paymentAccounts()->create([
            'type' => $data['type'],
            'provider' => $providerName,
            'channel' => $wallet ? $data['provider'] : 'bank_app',
            'label' => $wallet ? 'Mobile wallet'.($sameType ? ' '.($sameType + 1) : '') : 'Bank account '.chr(65 + $sameType % 26),
            'holder_name' => $data['holder_name'],
            'last4' => $last4,
            'status' => PaymentAccount::PENDING,
        ]);

        return $this->sendCode($account)->with('status', "{$account->label} added. Verify it to start paying from it.");
    }

    public function resend(Request $request, PaymentAccount $account): RedirectResponse
    {
        $this->own($request, $account);

        return $account->isActive() ? back() : $this->sendCode($account);
    }

    public function verify(Request $request, PaymentAccount $account): RedirectResponse
    {
        $this->own($request, $account);
        $data = $request->validate(['code' => ['required', 'digits:6']]);

        if ($account->isActive()) {
            return back();
        }
        if (! $account->verification_hash || ! $account->verification_expires_at?->isFuture()) {
            return back()->withErrors(['code' => 'That code has expired. Request a new one.']);
        }
        if (! Hash::check($data['code'], $account->verification_hash)) {
            return back()->withErrors(['code' => 'That code is not right.']);
        }

        $account->update(['status' => PaymentAccount::ACTIVE, 'verified_at' => now(), 'verification_hash' => null, 'verification_expires_at' => null]);

        if (! $request->user()->paymentAccounts()->where('is_default', true)->where('status', PaymentAccount::ACTIVE)->exists()) {
            $account->update(['is_default' => true]);
        }

        return back()->with('status', "{$account->label} is verified.");
    }

    public function makeDefault(Request $request, PaymentAccount $account): RedirectResponse
    {
        $this->own($request, $account);

        if (! $account->isActive()) {
            return back()->withErrors(['account' => 'Verify this account before making it your default.']);
        }

        $request->user()->paymentAccounts()->update(['is_default' => false]);
        $account->update(['is_default' => true]);

        return back()->with('status', "{$account->label} is now your default.");
    }

    public function destroy(Request $request, PaymentAccount $account): RedirectResponse
    {
        $this->own($request, $account);
        $wasDefault = $account->is_default;
        $account->delete();

        if ($wasDefault) {
            $request->user()->paymentAccounts()->where('status', PaymentAccount::ACTIVE)->orderBy('id')->first()?->update(['is_default' => true]);
        }

        return back()->with('status', 'Account removed.');
    }

    private function sendCode(PaymentAccount $account): RedirectResponse
    {
        $code = (string) random_int(100000, 999999);
        $account->update(['verification_hash' => Hash::make($code), 'verification_expires_at' => now()->addMinutes(10)]);

        $back = redirect()->route('customer.accounts.index');

        return config('bangla_qr.customer.demo_verification')
            ? $back->with('demo_code', ['account' => $account->id, 'code' => $code])
            : $back->withErrors(['account' => 'Account verification is not connected to an issuer yet, so this account cannot be verified.']);
    }

    private function own(Request $request, PaymentAccount $account): void
    {
        abort_unless((int) $account->user_id === $request->user()->id, 404);
    }
}
