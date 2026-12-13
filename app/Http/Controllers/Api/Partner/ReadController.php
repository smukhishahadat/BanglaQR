<?php

namespace App\Http\Controllers\Api\Partner;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Read-only endpoints: linked merchants and payments made on the client's QR codes. */
class ReadController extends Controller
{
    public function merchants(Request $request): JsonResponse
    {
        $merchants = $request->attributes->get('api_client')->merchants()->orderBy('business_name')->get();

        return response()->json(['data' => $merchants->map(fn ($m) => [
            'merchant_code' => $m->merchant_code,
            'business_name' => $m->business_name,
            'city' => $m->city,
            'status' => $m->status,
            'can_issue_qr' => $m->isApproved(),
        ])->values()]);
    }

    public function transactions(Request $request): JsonResponse
    {
        $client = $request->attributes->get('api_client');

        $request->validate([
            'status' => ['nullable', Rule::in(['success', 'failed'])],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = Transaction::with(['qrCode:id,public_id,external_ref', 'merchant:id,merchant_code'])
            ->whereIn('qr_code_id', $client->qrCodes()->select('id'))
            ->when($request->query('merchant_code'), fn ($q, $c) => $q->whereHas('merchant', fn ($m) => $m->where('merchant_code', $c)))
            ->when($request->query('qr_id'), fn ($q, $v) => $q->whereHas('qrCode', fn ($c) => $c->where('public_id', $v)))
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('from'), fn ($q, $v) => $q->where('paid_at', '>=', $v.' 00:00:00'))
            ->when($request->query('to'), fn ($q, $v) => $q->where('paid_at', '<=', $v.' 23:59:59'))
            ->latest('paid_at')
            ->paginate((int) $request->query('per_page', 25));

        return response()->json([
            'data' => $page->getCollection()->map(fn ($t) => [
                'txn_ref' => $t->psp_ref,
                'qr_id' => $t->qrCode?->public_id,
                'external_ref' => $t->qrCode?->external_ref,
                'merchant_code' => $t->merchant->merchant_code,
                'amount' => number_format((float) $t->amount, 2, '.', ''),
                'currency' => $t->currency,
                'channel' => $t->channel,
                'status' => $t->status,
                'paid_at' => $t->paid_at?->toIso8601String(),
            ])->values(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }
}
