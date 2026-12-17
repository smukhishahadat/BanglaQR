<?php

namespace App\Http\Controllers\MerchantPortal;

use App\Models\Refund;
use App\Services\RefundService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RefundController extends MerchantPortalController
{
    public function index(Request $request): View
    {
        $merchant = $this->merchant($request);

        return view('merchant.refunds.index', [
            'refunds' => $merchant->refunds()->with('transaction')->latest()->paginate(15),
            'merchant' => $merchant,
        ]);
    }

    public function create(Request $request, RefundService $service): View
    {
        $merchant = $this->merchant($request);
        $txn = null;
        $lookupError = null;

        if ($ref = trim((string) $request->query('reference'))) {
            $txn = $merchant->transactions()->where('psp_ref', $ref)->first();
            $lookupError = $txn ? null : "No payment with reference {$ref} was found on your account.";
        } elseif ($id = $request->query('transaction')) {
            $txn = $merchant->transactions()->findOrFail($id);
        }

        return view('merchant.refunds.create', [
            'txn' => $txn,
            'refundable' => $txn ? $service->refundable($txn) : 0,
            'lookupError' => $lookupError,
            'recent' => $merchant->transactions()->successful()->latest('paid_at')->take(8)->get(),
        ]);
    }

    public function store(Request $request, RefundService $service): RedirectResponse
    {
        $merchant = $this->merchant($request);
        $data = $request->validate([
            'transaction_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:1'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $txn = $merchant->transactions()->findOrFail($data['transaction_id']);

        try {
            $refund = $service->request($txn, (float) $data['amount'], $data['reason'], $request->user(), 'merchant');
        } catch (DomainException $e) {
            return back()->withErrors(['amount' => $e->getMessage()])->withInput();
        }

        return redirect()->route('merchant.refunds.index')->with('status', "Refund {$refund->reference} requested. Our accounts team will review it.");
    }
}
