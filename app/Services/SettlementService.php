<?php

namespace App\Services;

use App\Models\Merchant;
use App\Models\Settlement;
use App\Models\Transaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SettlementService
{
    /** Batch every unsettled successful transaction up to $until into one pending settlement. */
    public function generate(Merchant $merchant, Carbon $until): ?Settlement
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

            $settlement = Settlement::create([
                'reference' => 'STL-'.now()->format('ymd').'-'.strtoupper(Str::random(6)),
                'merchant_id' => $merchant->id,
                'period_start' => $txns->min('paid_at'),
                'period_end' => $txns->max('paid_at'),
                'txn_count' => $txns->count(),
                'gross_amount' => round($txns->sum('amount'), 2),
                'mdr_amount' => round($txns->sum('mdr_amount'), 2),
                'net_amount' => round($txns->sum('net_amount'), 2),
                'status' => Settlement::PENDING,
            ]);

            Transaction::whereIn('id', $txns->pluck('id'))->update(['settlement_id' => $settlement->id]);

            return $settlement;
        });
    }

    /** @return int number of settlements created */
    public function generateForAll(Carbon $until, ?int $merchantId = null): int
    {
        return Merchant::where('status', Merchant::APPROVED)
            ->when($merchantId, fn ($q, $id) => $q->whereKey($id))
            ->get()
            ->filter(fn (Merchant $m) => $this->generate($m, $until) !== null)
            ->count();
    }
}
