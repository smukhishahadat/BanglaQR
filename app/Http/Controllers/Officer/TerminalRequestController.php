<?php

namespace App\Http\Controllers\Officer;

use App\Models\Merchant;
use App\Models\TerminalRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Terminal Requests: ask operations to supply QR stands, soundboxes or POS terminals for the officer's merchants. */
class TerminalRequestController extends OfficerController
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('officer.terminals.index', [
            'requests' => TerminalRequest::with('merchant:id,business_name')->where('requested_by', $user->id)->latest()->paginate(15),
            'merchants' => Merchant::where('onboarded_by', $user->id)->where('status', Merchant::APPROVED)->orderBy('business_name')->get(['id', 'business_name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'merchant_id' => ['required', Rule::exists('merchants', 'id')->where('onboarded_by', $request->user()->id)->where('status', Merchant::APPROVED)],
            'type' => ['required', Rule::in(array_keys(config('bangla_qr.terminal_types')))],
            'quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], ['merchant_id.exists' => 'Choose one of your approved merchants.']);

        $req = TerminalRequest::create($data + ['reference' => 'TRM-'.now()->format('ymd').'-'.strtoupper(Str::random(5)), 'requested_by' => $request->user()->id]);

        return back()->with('status', "Request {$req->reference} sent to operations.");
    }
}
