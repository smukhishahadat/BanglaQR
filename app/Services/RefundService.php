<?php

namespace App\Services;

use App\Models\Refund;
use App\Models\Transaction;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Refund lifecycle: requested -> approved | rejected -> refunded.
 * Approved and refunded refunds are recovered from the merchant's next settlement (see SettlementService).
 */
class RefundService
{
    /** What can still be refunded on a payment (rejected requests don't count). */
    public function refundable(Transaction $txn): float
    {
        $used = (float) $txn->refunds()->where('status', '!=', Refund::REJECTED)->sum('amount');

        return round((float) $txn->amount - $used, 2);
    }

    public function request(Transaction $txn, float $amount, string $reason, User $by, string $via): Refund
    {
        $amount = round($amount, 2);
        $days = (int) config('bangla_qr.refunds.window_days');

        if ($txn->status !== Transaction::SUCCESS) {
            throw new DomainException('Only successful payments can be refunded.');
        }
        if ($txn->paid_at === null || $txn->paid_at->lt(now()->subDays($days))) {
            throw new DomainException("Refunds must be requested within {$days} days of the payment.");
        }
        if ($amount <= 0) {
            throw new DomainException('The refund amount must be greater than zero.');
        }

        return DB::transaction(function () use ($txn, $amount, $reason, $by, $via) {
            $txn = Transaction::whereKey($txn->id)->lockForUpdate()->firstOrFail();
            $left = $this->refundable($txn);

            if ($amount > $left + 0.001) {
                throw new DomainException('This exceeds what is left to refund on the payment (৳'.number_format($left, 2).').');
            }

            $mdr = config('bangla_qr.refunds.return_mdr') && (float) $txn->amount > 0
                ? round($amount * (float) $txn->mdr_amount / (float) $txn->amount, 2)
                : 0.0;

            return Refund::create([
                'reference' => 'RF-'.now()->format('ymd').'-'.strtoupper(Str::random(6)),
                'transaction_id' => $txn->id,
                'merchant_id' => $txn->merchant_id,
                'amount' => $amount,
                'mdr_returned' => $mdr,
                'merchant_debit' => round($amount - $mdr, 2),
                'reason' => $reason,
                'status' => Refund::REQUESTED,
                'requested_by' => $by->id,
                'requested_via' => $via,
            ]);
        });
    }

    public function decide(Refund $refund, string $action, User $by, ?string $note): Refund
    {
        if ($refund->status !== Refund::REQUESTED) {
            throw new DomainException('This refund has already been decided.');
        }
        if ((int) $refund->requested_by === $by->id) {
            throw new DomainException('You raised this refund, so someone else must decide it.');
        }
        if ($action === 'reject' && blank($note)) {
            throw new DomainException('Give a reason for rejecting the refund.');
        }

        $refund->update([
            'status' => $action === 'approve' ? Refund::APPROVED : Refund::REJECTED,
            'decided_by' => $by->id,
            'decided_at' => now(),
            'decision_note' => $note,
        ]);

        return $refund;
    }

    /** Record that the payer has been paid back through the PSP / switch. */
    public function complete(Refund $refund, string $pspRef, User $by): Refund
    {
        if ($refund->status !== Refund::APPROVED) {
            throw new DomainException('Only approved refunds can be marked as refunded.');
        }

        $refund->update([
            'status' => Refund::REFUNDED, 'psp_refund_ref' => $pspRef, 'refunded_at' => now(), 'refunded_by' => $by->id,
        ]);

        return $refund;
    }
}
