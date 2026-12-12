<?php

namespace App\Services;

use App\Models\Merchant;
use App\Models\Refund;
use App\Models\Settlement;
use App\Models\Transaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SettlementService
{
    /**
     * Batch every unsettled successful transaction up to $until into one settlement awaiting approval,
     * recovering approved / refunded refunds from it. If the refunds would take the net to zero or below,
     * nothing is created and everything carries forward to the next run.
     */
    public function generate(Merchant $merchant, Carbon $until, ?int $by = null): ?Settlement
    {
        return DB::transaction(function () use ($merchant, $until) {
            $txns = $merchant->transactions()
                ->where('status', Transaction::SUCCESS)
                ->whereNull('settlement_id')
                ->where('paid_at', '<=', $until)
                ->lockForUpdate()
                ->get();

            if ($txns->isEmpty()) {
                return null;
            }

            $refunds = Refund::where('merchant_id', $merchant->id)
                ->whereIn('status', [Refund::APPROVED, Refund::REFUNDED])
                ->whereNull('settlement_id')
                ->lockForUpdate()
                ->get();

            $txnNet = round($txns->sum('net_amount'), 2);
            $debit = round($refunds->sum('merchant_debit'), 2);

            if ($txnNet - $debit <= 0) {
                return null;
            }

            $settlement = Settlement::create([
                'reference' => 'STL-'.now()->format('ymd').'-'.strtoupper(Str::random(6)),
                'merchant_id' => $merchant->id,
                'period_start' => $txns->min('paid_at'),
                'period_end' => $txns->max('paid_at'),
                'txn_count' => $txns->count(),
                'gross_amount' => round($txns->sum('amount'), 2),
                'mdr_amount' => round($txns->sum('mdr_amount'), 2),
                'refund_amount' => $debit,
                'net_amount' => round($txnNet - $debit, 2),
                'status' => Settlement::PENDING,
                'generated_by' => $by,
            ]);

            Transaction::whereIn('id', $txns->pluck('id'))->update(['settlement_id' => $settlement->id]);
            Refund::whereIn('id', $refunds->pluck('id'))->update(['settlement_id' => $settlement->id]);

            return $settlement;
        });
    }

    /** @return int number of settlements created */
    public function generateForAll(Carbon $until, ?int $merchantId = null, ?int $by = null): int
    {
        return Merchant::where('status', Merchant::APPROVED)
            ->when($merchantId, fn ($q, $id) => $q->whereKey($id))
            ->get()
            ->filter(fn (Merchant $m) => $this->generate($m, $until, $by) !== null)
            ->count();
    }
}
