<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (! Auth::attempt($credentials + ['is_active' => true], $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'These credentials do not match an active account.'])->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->route(Auth::user()->homeRoute());
    }

    public function showRegister(): View
    {
        return view('auth.register');
    }

    /** Public merchant sign-up: creates the merchant's login plus a pending merchant application. */
    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'business_name' => ['required', 'string', 'max:120'],
            'mcc' => ['required', Rule::in(array_keys(config('bangla_qr.mcc')))],
            'trade_license_no' => ['nullable', 'string', 'max:50'],
            'nid_no' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:60'],
        ]);

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'password' => $data['password'],
                'role' => User::MERCHANT,
            ]);

            $merchant = $user->merchant()->create([
                'business_name' => $data['business_name'],
                'business_type' => config('bangla_qr.mcc')[$data['mcc']],
                'mcc' => $data['mcc'],
                'trade_license_no' => $data['trade_license_no'] ?? null,
                'nid_no' => $data['nid_no'] ?? null,
                'phone' => $data['phone'],
                'address' => $data['address'] ?? null,
                'city' => $data['city'],
                'bank_account_name' => $data['business_name'],
                'status' => Merchant::PENDING,
                'mdr_percent' => config('bangla_qr.default_mdr'),
            ]);

            $merchant->logEvent('submitted', 'Application submitted online.', $user);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('merchant.dashboard')
            ->with('status', 'Application received. Our team will review it shortly.');
    }

    public function showRegisterCustomer(): View
    {
        return view('auth.register-customer');
    }

    /** Public sign-up for people who pay: a login plus a profile with default limits. They set a PIN and link an account next. */
    public function registerCustomer(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['required', 'regex:/^[0-9+][0-9 \-]{7,18}$/'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], ['phone.regex' => 'Enter your mobile number using digits only.']);

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'],
                'password' => $data['password'], 'role' => User::CUSTOMER,
            ]);
            $user->profile()->create([
                'monthly_limit' => config('bangla_qr.customer.default_monthly_limit'),
                'per_payment_limit' => config('bangla_qr.customer.default_per_payment_limit'),
            ]);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('customer.dashboard')->with('status', 'Welcome! Set a payment PIN and link an account to start paying.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
