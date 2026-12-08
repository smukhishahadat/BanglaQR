<?php

namespace App\Services;

use App\Models\Merchant;
use App\Models\Transaction;
use Illuminate\Support\Collection;

/** Exception reports for the Acquirer Officer: failure spikes and high-value payments. */
class RiskMonitor
{
    /** Merchants whose failed share in the window meets the configured threshold. */
    public function failureRates(int $days = 7): Collection
    {
        $cfg = config('bangla_qr.risk');
        $since = now()->subDays($days)->startOfDay();

        $rows = Transaction::where('paid_at', '>=', $since)
            ->selectRaw("merchant_id, count(*) as attempts, sum(case when status = 'failed' then 1 else 0 end) as failed, sum(case when status = 'success' then amount else 0 end) as volume")
            ->groupBy('merchant_id')
            ->get()
            ->map(fn ($r) => (object) [
                'merchant_id' => $r->merchant_id,
                'attempts' => (int) $r->attempts,
                'failed' => (int) $r->failed,
                'volume' => (float) $r->volume,
                'rate' => $r->attempts ? round($r->failed / $r->attempts * 100, 1) : 0.0,
            ])
            ->filter(fn ($r) => $r->attempts >= $cfg['min_attempts'] && $r->rate >= $cfg['failure_rate_pct'])
            ->sortByDesc('rate')
            ->values();

        $merchants = Merchant::whereIn('id', $rows->pluck('merchant_id'))->get()->keyBy('id');

        return $rows->each(fn ($r) => $r->merchant = $merchants[$r->merchant_id]);
    }

    /** Successful payments at or above the high-value threshold. */
    public function highValue(int $days = 7, int $limit = 50): Collection
    {
        return Transaction::with('merchant')
            ->successful()
            ->where('paid_at', '>=', now()->subDays($days)->startOfDay())
            ->where('amount', '>=', config('bangla_qr.risk.high_value'))
            ->latest('paid_at')
            ->limit($limit)
            ->get();
    }
}
