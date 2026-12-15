<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\Refund;
use App\Models\Settlement;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        [$from, $to] = $this->range($request);
        $window = [$from->copy()->startOfDay(), $to->copy()->endOfDay()];

        $t = Transaction::whereBetween('paid_at', $window)
            ->selectRaw("count(*) as attempts, sum(case when status = 'success' then 1 else 0 end) as ok, sum(case when status = 'success' then amount else 0 end) as volume, sum(case when status = 'success' then mdr_amount else 0 end) as mdr")
            ->first();

        $ok = (int) $t->ok;

        return view('admin.reports.index', [
            'from' => $from, 'to' => $to,
            'summary' => [
                'attempts' => (int) $t->attempts, 'ok' => $ok, 'failed' => (int) $t->attempts - $ok,
                'rate' => $t->attempts ? round($ok / $t->attempts * 100, 1) : 0.0,
                'volume' => (float) $t->volume, 'avg' => $ok ? (float) $t->volume / $ok : 0.0, 'mdr' => (float) $t->mdr,
                'refunds' => (float) Refund::whereIn('status', [Refund::APPROVED, Refund::REFUNDED])->whereBetween('created_at', $window)->sum('amount'),
                'paidOut' => (float) Settlement::where('status', Settlement::PAID)->whereBetween('paid_at', $window)->sum('net_amount'),
            ],
            'channels' => Transaction::whereBetween('paid_at', $window)
                ->selectRaw("channel, count(*) as attempts, sum(case when status = 'success' then 1 else 0 end) as ok, sum(case when status = 'success' then amount else 0 end) as volume")
                ->groupBy('channel')->orderByDesc('volume')->get(),
            'daily' => Transaction::whereBetween('paid_at', $window)
                ->selectRaw("DATE(paid_at) as day, count(*) as attempts, sum(case when status = 'success' then 1 else 0 end) as ok, sum(case when status = 'success' then amount else 0 end) as volume")
                ->groupBy('day')->orderByDesc('day')->get(),
            'top' => $this->byMerchant($window, 10),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);
        $rows = $this->byMerchant([$from->copy()->startOfDay(), $to->copy()->endOfDay()], null);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Merchant code', 'Merchant', 'Attempts', 'Successful', 'Failed', 'Success rate %', 'Volume (BDT)', 'MDR (BDT)', 'Net to merchant (BDT)'], ',', '"', '');
            foreach ($rows as $r) {
                fputcsv($out, [$r->merchant?->merchant_code, $r->merchant?->business_name, $r->attempts, $r->ok, $r->attempts - $r->ok,
                    $r->attempts ? round($r->ok / $r->attempts * 100, 1) : 0, $r->volume, $r->mdr, $r->net], ',', '"', '');
            }
            fclose($out);
        }, "merchant-report-{$from->format('Ymd')}-{$to->format('Ymd')}.csv", ['Content-Type' => 'text/csv']);
    }

    private function byMerchant(array $window, ?int $limit)
    {
        $rows = Transaction::whereBetween('paid_at', $window)
            ->selectRaw("merchant_id, count(*) as attempts, sum(case when status = 'success' then 1 else 0 end) as ok, sum(case when status = 'success' then amount else 0 end) as volume, sum(case when status = 'success' then mdr_amount else 0 end) as mdr, sum(case when status = 'success' then net_amount else 0 end) as net")
            ->groupBy('merchant_id')->orderByDesc('volume')
            ->when($limit, fn ($q) => $q->limit($limit))->get();

        $merchants = Merchant::whereIn('id', $rows->pluck('merchant_id'))->get()->keyBy('id');

        return $rows->each(fn ($r) => $r->merchant = $merchants[$r->merchant_id] ?? null);
    }

    /** @return array{0:\Illuminate\Support\Carbon,1:\Illuminate\Support\Carbon} */
    private function range(Request $request): array
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        $to = $request->filled('to') ? now()->parse($request->query('to')) : now();
        $from = $request->filled('from') ? now()->parse($request->query('from')) : $to->copy()->subDays(29);

        return $from->gt($to) ? [$to, $from] : [$from, $to];
    }
}
