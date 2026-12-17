<?php

namespace App\Services;

use App\Models\Merchant;
use App\Models\QrCode;
use App\Models\Transaction;
use DomainException;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    /**
     * Record a payment notification from the PSP / switch.
     * Idempotent on psp_ref. Throws DomainException for business-rule violations.
     *
     * @param array{psp_ref:string, amount:float|int|string, channel:string, status?:string,
     *              qr_reference?:?string, qr_code_id?:?int, payer_name?:?string,
     *              payer_account?:?string, paid_at?:mixed} $data
     */
    public function record(Merchant $merchant, array $data): Transaction
    {
        $existing = Transaction::where('psp_ref', $data['psp_ref'])->first();
        if ($existing) {
            if ($existing->merchant_id !== $merchant->id) {
                throw new DomainException('PSP reference already used by another merchant.');
            }

            return $existing;
        }

        if (! $merchant->isApproved()) {
            throw new DomainException('Merchant is not active for acquiring.');
        }

        $status = $data['status'] ?? Transaction::SUCCESS;
        $amount = round((float) $data['amount'], 2);

        $txn = DB::transaction(function () use ($merchant, $data, $status, $amount) {
            $qr = $this->resolveQr($merchant, $data);

            if ($qr && $status === Transaction::SUCCESS && $qr->type === QrCode::TYPE_DYNAMIC) {
                if ($qr->status !== QrCode::ACTIVE) {
                    throw new DomainException('Dynamic QR has already been used or disabled.');
                }
                if ($qr->isExpired()) {
                    throw new DomainException('Dynamic QR has expired.');
                }
                if (abs((float) $qr->amount - $amount) > 0.001) {
                    throw new DomainException('Paid amount does not match the dynamic QR amount.');
                }
            }

            $ok = $status === Transaction::SUCCESS;
            $mdr = $ok ? round($amount * (float) $merchant->mdr_percent / 100, 2) : 0.0;

            $txn = Transaction::create([
                'psp_ref' => $data['psp_ref'],
                'merchant_id' => $merchant->id,
                'qr_code_id' => $qr?->id,
                'outlet_id' => $qr?->outlet_id,
                'cashier_id' => $qr?->cashier_id,
                'customer_id' => $data['customer_id'] ?? null,
                'payment_account_id' => $data['payment_account_id'] ?? null,
                'amount' => $amount,
                'mdr_amount' => $mdr,
                'net_amount' => $ok ? round($amount - $mdr, 2) : 0,
                'currency' => 'BDT',
                'channel' => $data['channel'],
                'payer_name' => $data['payer_name'] ?? null,
                'payer_account' => $data['payer_account'] ?? null,
                'status' => $status,
                'paid_at' => $data['paid_at'] ?? now(),
            ]);

            if ($ok && $qr && $qr->type === QrCode::TYPE_DYNAMIC) {
                $qr->update(['status' => QrCode::USED]);
            }

            return $txn;
        });

        // Tell the partner that created the QR code. A webhook problem must never undo a recorded payment.
        try {
            app(PartnerWebhooks::class)->paymentEvent($txn);
        } catch (\Throwable $e) {
            report($e);
        }

        return $txn;
    }

    private function resolveQr(Merchant $merchant, array $data): ?QrCode
    {
        if (! empty($data['qr_reference'])) {
            $qr = QrCode::where('merchant_id', $merchant->id)
                ->where('reference', $data['qr_reference'])
                ->lockForUpdate()
                ->first();

            if (! $qr) {
                throw new DomainException('Unknown QR reference for this merchant.');
            }

            return $qr;
        }

        if (! empty($data['qr_code_id'])) {
            return QrCode::where('merchant_id', $merchant->id)->find($data['qr_code_id']);
        }

        return null;
    }
}
