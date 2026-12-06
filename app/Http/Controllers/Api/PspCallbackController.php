<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\Transaction;
use App\Services\PaymentService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Receives payment notifications from the PSP / national switch.
 * Body is JSON; header X-Signature carries hex HMAC-SHA256 of the raw body.
 */
class PspCallbackController extends Controller
{
    public function __invoke(Request $request, PaymentService $payments): JsonResponse
    {
        $data = $request->validate([
            'txn_ref' => ['required', 'string', 'max:64'],
            'merchant_code' => ['required', 'string', 'exists:merchants,merchant_code'],
            'qr_reference' => ['nullable', 'string', 'max:25'],
            'amount' => ['required', 'numeric', 'min:1'],
            'channel' => ['required', Rule::in(array_keys(config('bangla_qr.channels')))],
            'status' => ['required', Rule::in([Transaction::SUCCESS, Transaction::FAILED])],
            'payer_name' => ['nullable', 'string', 'max:100'],
            'payer_account' => ['nullable', 'string', 'max:30'],
            'paid_at' => ['nullable', 'date'],
        ]);

        $merchant = Merchant::where('merchant_code', $data['merchant_code'])->firstOrFail();

        try {
            $txn = $payments->record($merchant, [
                'psp_ref' => $data['txn_ref'],
                'amount' => $data['amount'],
                'channel' => $data['channel'],
                'status' => $data['status'],
                'qr_reference' => $data['qr_reference'] ?? null,
                'payer_name' => $data['payer_name'] ?? null,
                'payer_account' => $data['payer_account'] ?? null,
                'paid_at' => $data['paid_at'] ?? null,
            ]);
        } catch (DomainException $e) {
            return response()->json(['status' => 'rejected', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'ok',
            'txn_ref' => $txn->psp_ref,
            'state' => $txn->status,
            'amount' => $txn->amount,
            'mdr' => $txn->mdr_amount,
            'net' => $txn->net_amount,
        ], $txn->wasRecentlyCreated ? 201 : 200);
    }
}
