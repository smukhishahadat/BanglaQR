<?php

namespace App\Http\Controllers\MerchantPortal;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends MerchantPortalController
{
    public function edit(Request $request): View
    {
        $merchant = $this->merchant($request);

        return view('merchant.profile', [
            'merchant' => $merchant,
            'user' => $request->user(),
            // What the onboarding manager has verified so far, read-only.
            'kyc' => collect(config('bangla_qr.onboarding.kyc'))->map(fn ($label, $key) => ['label' => $label, 'done' => (bool) ($merchant->kyc_checks[$key] ?? false)]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $merchant = $this->merchant($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:20'],
            'business_name' => ['required', 'string', 'max:120'],
            'mcc' => ['required', Rule::in(array_keys(config('bangla_qr.mcc')))],
            'trade_license_no' => ['nullable', 'string', 'max:50'],
            'nid_no' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:60'],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'bank_branch' => ['nullable', 'string', 'max:80'],
            'bank_account_name' => ['nullable', 'string', 'max:120'],
            'bank_account_no' => ['nullable', 'string', 'max:40'],
        ]);

        $request->user()->update(['name' => $data['name'], 'phone' => $data['phone']]);

        $merchant->update([
            'business_name' => $data['business_name'],
            'business_type' => config('bangla_qr.mcc')[$data['mcc']],
            'mcc' => $data['mcc'],
            'phone' => $data['phone'],
        ] + collect($data)->except(['name', 'phone', 'business_name', 'mcc'])->all());

        if ($merchant->status === 'info_requested') {
            $merchant->update(['status' => 'pending', 'kyc_checks' => null]);
            $merchant->logEvent('resubmitted', 'Merchant updated their details and resubmitted.', $request->user());

            return back()->with('status', 'Thanks. Your application is back in the review queue.');
        }

        return back()->with('status', 'Profile saved. Existing QR codes keep their original details; create new ones to reflect changes.');
    }
}
