<?php

namespace App\Http\Controllers\Api\Partner;

use App\Http\Controllers\Controller;
use App\Models\ApiClient;
use App\Models\Merchant;
use App\Models\QrCode;
use App\Services\BanglaQrGenerator;
use App\Services\QrIssuer;
use App\Support\ApiError;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class QrCodeController extends Controller
{
    public function store(Request $request, QrIssuer $issuer): JsonResponse
    {
        $client = $this->client($request);

        $data = $request->validate([
            'merchant_code' => ['required', 'string', 'max:20'],
            'type' => ['required', Rule::in([QrCode::TYPE_STATIC, QrCode::TYPE_DYNAMIC])],
            'label' => ['required', 'string', 'max:80'],
            'amount' => ['required_if:type,dynamic', 'prohibited_if:type,static', 'nullable', 'numeric', 'min:1', 'max:'.config('bangla_qr.partner.max_amount')],
            'expires_in' => ['prohibited_if:type,static', 'nullable', 'integer', 'min:1', 'max:10080'],
            'external_ref' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._:\-]+$/'],
        ]);

        // Unknown and unlinked merchants look the same, so codes can't be probed.
        $merchant = $client->merchants()->where('merchant_code', $data['merchant_code'])->first();
        if (! $merchant) {
            return ApiError::response('merchant_not_linked', 'This API client is not linked to that merchant.', 403);
        }
        if (! $merchant->isApproved()) {
            return ApiError::response('merchant_not_active', "The merchant cannot issue QR codes while its status is '{$merchant->status}'.", 409);
        }

        $dynamic = $data['type'] === QrCode::TYPE_DYNAMIC;
        $amount = $dynamic ? round((float) $data['amount'], 2) : null;
        $ref = $data['external_ref'] ?? null;

        if ($ref && ($existing = $client->qrCodes()->where('external_ref', $ref)->first())) {
            return $this->replay($request, $existing, $merchant, $data['type'], $amount);
        }

        try {
            $qr = $issuer->issue(
                $merchant, $data['type'], $data['label'], $amount,
                $dynamic ? (int) ($data['expires_in'] ?? config('bangla_qr.partner.default_expiry_minutes')) : null,
                $client, $ref,
            );
        } catch (UniqueConstraintViolationException) {
            // Two identical requests raced; the other one won.
            return $this->replay($request, $client->qrCodes()->where('external_ref', $ref)->firstOrFail(), $merchant, $data['type'], $amount);
        }

        return response()->json(['data' => $this->present($qr->load('merchant'), $request)], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $client = $this->client($request);

        $request->validate([
            'type' => ['nullable', Rule::in([QrCode::TYPE_STATIC, QrCode::TYPE_DYNAMIC])],
            'status' => ['nullable', Rule::in(['active', 'used', 'disabled', 'expired'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $status = $request->query('status');

        $page = $client->qrCodes()->with('merchant')
            ->when($request->query('merchant_code'), fn ($q, $c) => $q->whereHas('merchant', fn ($m) => $m->where('merchant_code', $c)))
            ->when($request->query('external_ref'), fn ($q, $v) => $q->where('external_ref', $v))
            ->when($request->query('type'), fn ($q, $v) => $q->where('type', $v))
            ->when($status === 'expired', fn ($q) => $q->where('status', QrCode::ACTIVE)->where('expires_at', '<', now()))
            ->when($status === 'active', fn ($q) => $q->where('status', QrCode::ACTIVE)->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>=', now())))
            ->when(in_array($status, ['used', 'disabled'], true), fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->paginate((int) $request->query('per_page', 25));

        return response()->json([
            'data' => $page->getCollection()->map(fn ($qr) => $this->present($qr, $request))->values(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $qr = $this->find($request, $id)->load('merchant');
        $paid = $qr->transactions()->where('status', 'success')->latest('paid_at')->first();

        return response()->json(['data' => $this->present($qr, $request) + [
            'payment' => $paid ? [
                'txn_ref' => $paid->psp_ref, 'amount' => number_format((float) $paid->amount, 2, '.', ''),
                'channel' => $paid->channel, 'paid_at' => $paid->paid_at?->toIso8601String(),
            ] : null,
        ]]);
    }

    public function image(Request $request, string $id, BanglaQrGenerator $generator): Response
    {
        $qr = $this->find($request, $id);
        $size = min(1024, max(128, (int) $request->query('size', 320)));

        return response($generator->svg($qr->payload, $size), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, max-age=60',
        ]);
    }

    public function disable(Request $request, string $id): JsonResponse
    {
        $qr = $this->find($request, $id)->load('merchant');

        if ($qr->status === QrCode::USED) {
            return ApiError::response('qr_already_used', 'This dynamic QR code has already been paid and cannot be disabled.', 409);
        }

        if ($qr->status !== QrCode::DISABLED) {
            $qr->update(['status' => QrCode::DISABLED]);
        }

        return response()->json(['data' => $this->present($qr, $request)]);
    }

    private function replay(Request $request, QrCode $existing, Merchant $merchant, string $type, ?float $amount): JsonResponse
    {
        $same = $existing->merchant_id === $merchant->id
            && $existing->type === $type
            && abs((float) $existing->amount - (float) $amount) < 0.001;

        if (! $same) {
            return ApiError::response('external_ref_conflict', 'This external_ref was already used for a different merchant, type or amount.', 409);
        }

        return response()->json(['data' => $this->present($existing->load('merchant'), $request)], 200, ['Idempotent-Replay' => 'true']);
    }

    private function find(Request $request, string $id): QrCode
    {
        return $this->client($request)->qrCodes()->where('public_id', $id)->firstOrFail();
    }

    private function client(Request $request): ApiClient
    {
        return $request->attributes->get('api_client');
    }

    private function present(QrCode $qr, Request $request): array
    {
        $out = [
            'id' => $qr->public_id,
            'type' => $qr->type,
            'merchant_code' => $qr->merchant->merchant_code,
            'label' => $qr->label,
            'external_ref' => $qr->external_ref,
            'reference' => $qr->reference,
            'amount' => $qr->amount !== null ? number_format((float) $qr->amount, 2, '.', '') : null,
            'currency' => 'BDT',
            'status' => $qr->displayStatus(),
            'expires_at' => $qr->expires_at?->toIso8601String(),
            'payload' => $qr->payload,
            'image_url' => route('api.partner.qr.image', ['id' => $qr->public_id]),
            'created_at' => $qr->created_at?->toIso8601String(),
        ];

        if ($request->query('include') === 'svg') {
            $out['image_svg'] = app(BanglaQrGenerator::class)->svg($qr->payload, 320);
        }

        return $out;
    }
}
