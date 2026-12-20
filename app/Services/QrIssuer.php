<?php

namespace App\Services;

use App\Models\ApiClient;
use App\Models\Merchant;
use App\Models\QrCode;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Single place that mints QR codes, used by the merchant portal and the partner API. */
class QrIssuer
{
    public function __construct(private readonly BanglaQrGenerator $generator)
    {
    }

    public function issue(
        Merchant $merchant,
        string $type,
        string $label,
        ?float $amount = null,
        ?int $expiresInMinutes = null,
        ?ApiClient $client = null,
        ?string $externalRef = null,
        ?int $outletId = null,
        ?int $cashierId = null,
        ?int $issuedBy = null,
    ): QrCode {
        $dynamic = $type === QrCode::TYPE_DYNAMIC;

        if ($dynamic && ($amount === null || $amount <= 0)) {
            throw new InvalidArgumentException('A dynamic QR code needs an amount.');
        }

        $amount = $dynamic ? round($amount, 2) : null;
        $reference = $dynamic ? 'INV'.strtoupper(Str::random(10)) : null;

        return $merchant->qrCodes()->create([
            'api_client_id' => $client?->id,
            'outlet_id' => $outletId,
            'cashier_id' => $cashierId,
            'issued_by' => $issuedBy,
            'external_ref' => $externalRef,
            'type' => $type,
            'label' => $label,
            'reference' => $reference,
            'amount' => $amount,
            'payload' => $this->generator->build($merchant, $amount, $reference),
            'status' => QrCode::ACTIVE,
            'expires_at' => $dynamic && $expiresInMinutes ? now()->addMinutes($expiresInMinutes) : null,
        ]);
    }
}
