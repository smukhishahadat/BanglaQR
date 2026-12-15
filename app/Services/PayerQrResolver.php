<?php

namespace App\Services;

use App\Models\Merchant;
use App\Models\QrCode;
use DomainException;

/**
 * Turns whatever a customer scanned or typed into "pay this merchant, this much".
 * Accepts the raw Bangla QR (EMV) string a camera reads, a QR ID (BQR-0012841), a bill reference (INV...) or a QR's public id.
 */
class PayerQrResolver
{
    public function __construct(private readonly BanglaQrGenerator $generator)
    {
    }

    /** @return array{merchant:Merchant, qr:?QrCode, amount:?float} */
    public function resolve(string $code): array
    {
        $code = trim($code);
        if ($code === '') {
            throw new DomainException('Scan a QR code or enter a QR ID.');
        }

        $qr = null;
        $merchant = null;
        $amount = null;

        if (str_starts_with($code, '0002')) {
            if (! $this->generator->isValid($code)) {
                throw new DomainException('This QR code is damaged or is not a valid Bangla QR.');
            }

            $fields = $this->generator->parse($code);
            $merchant = Merchant::where('merchant_code', $fields[(int) config('bangla_qr.account_tag')]['01'] ?? null)->first();
            if (! $merchant) {
                throw new DomainException('This QR code does not belong to a merchant we know.');
            }

            $amount = isset($fields['54']) ? (float) $fields['54'] : null;
            $reference = $fields[62]['05'] ?? null;

            $qr = $reference
                ? QrCode::where('merchant_id', $merchant->id)->where('reference', $reference)->first()
                : QrCode::where('merchant_id', $merchant->id)->where('payload', $code)->first();

            if ($reference && ! $qr) {
                throw new DomainException('This bill is not recognised.');
            }
        } elseif (preg_match('/^BQR-?0*(\d+)$/i', $code, $m)) {
            $qr = QrCode::with('merchant')->find((int) $m[1]);
        } elseif (preg_match('/^INV[A-Z0-9]{6,}$/i', $code)) {
            $qr = QrCode::with('merchant')->where('reference', strtoupper($code))->first();
        } elseif (preg_match('/^[0-9a-z]{26}$/i', $code)) {
            $qr = QrCode::with('merchant')->whereIn('public_id', [$code, strtoupper($code), strtolower($code)])->first();
        } else {
            throw new DomainException('We could not read that code. Enter a QR ID like BQR-0012841.');
        }

        if ($qr) {
            $merchant = $qr->merchant;
            $amount = $qr->amount !== null ? (float) $qr->amount : $amount;

            if ($qr->status === QrCode::DISABLED) {
                throw new DomainException('This QR code has been switched off by the merchant.');
            }
            if ($qr->status === QrCode::USED) {
                throw new DomainException('This bill has already been paid.');
            }
            if ($qr->isExpired()) {
                throw new DomainException('This QR code has expired. Ask the merchant for a new one.');
            }
        }

        if (! $merchant) {
            throw new DomainException('We could not find that QR code.');
        }
        if (! $merchant->isApproved()) {
            throw new DomainException('This merchant is not accepting payments right now.');
        }

        return ['merchant' => $merchant, 'qr' => $qr, 'amount' => $amount];
    }
}
