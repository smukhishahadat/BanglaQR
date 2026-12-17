<?php

namespace App\Http\Controllers\MerchantPortal;

use App\Models\Cashier;
use App\Models\Outlet;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends MerchantPortalController
{
    private const SUMS = "count(*) as attempts, sum(case when status = 'success' then 1 else 0 end) as ok, sum(case when status = 'success' then amount else 0 end) as volume, sum(case when status = 'success' then mdr_amount else 0 end) as fees, sum(case when status = 'success' then net_amount else 0 end) as net";

    public function index(Request $request): View
    {
        $m = $this->merchant($request);
        $outlet = $this->outlet($request);
        [$from, $to] = $this->range($request);
        $window = [$from->copy()->startOfDay(), $to->copy()->endOfDay()];

        $q = fn () => $this->scoped($m->transactions()->whereBetween('paid_at', $window), $request);
        $t = $q()->selectRaw(self::SUMS)->first();

        $refunds = (float) $m->refunds()->whereIn('status', ['approved', 'refunded'])->whereBetween('created_at', $window)
            ->when($outlet, fn ($r) => $r->whereHas('transaction', fn ($x) => $x->where('outlet_id', $outlet->id)))->sum('merchant_debit');

        $byOutlet = $outlet ? collect() : $q()->selectRaw('outlet_id, '.self::SUMS)->groupBy('outlet_id')->orderByDesc('volume')->get();
        $byCashier = $q()->selectRaw('cashier_id, '.self::SUMS)->groupBy('cashier_id')->orderByDesc('volume')->get();
        $outletNames = Outlet::whereIn('id', $byOutlet->pluck('outlet_id'))->pluck('name', 'id');
        $cashiers = Cashier::with('outlet:id,name')->whereIn('id', $byCashier->pluck('cashier_id'))->get()->keyBy('id');

        return view('merchant.reports.index', [
            'from' => $from, 'to' => $to, 'outlet' => $outlet,
            'summary' => [
                'attempts' => (int) $t->attempts, 'ok' => (int) $t->ok, 'volume' => (float) $t->volume, 'fees' => (float) $t->fees,
                'refunds' => $refunds, 'net' => round((float) $t->net - $refunds, 2),
                'avg' => $t->ok ? (float) $t->volume / $t->ok : 0.0,
            ],
            'byOutlet' => $byOutlet->each(fn ($r) => $r->name = $outletNames[$r->outlet_id] ?? 'Not linked to an outlet'),
            'byCashier' => $byCashier->each(fn ($r) => $r->name = isset($cashiers[$r->cashier_id])
                ? $cashiers[$r->cashier_id]->counter.' · '.$cashiers[$r->cashier_id]->outlet->name : 'Not linked to a counter'),
            'daily' => $q()->selectRaw('DATE(paid_at) as day, '.self::SUMS)->groupBy('day')->orderByDesc('day')->get(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $m = $this->merchant($request);
        [$from, $to] = $this->range($request);
        $rows = $this->scoped($m->transactions()->with(['outlet:id,name', 'cashier:id,counter'])->whereBetween('paid_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()]), $request)->orderBy('paid_at');

        return response()->streamDownload(function () use ($rows, $m, $from, $to) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Statement', $m->business_name, $m->merchant_code, $from->toDateString().' to '.$to->toDateString()], ',', '"', '');
            fputcsv($out, ['Date', 'Reference', 'Outlet', 'Cashier', 'Channel', 'Status', 'Amount', 'Fee', 'Net'], ',', '"', '');
            $rows->chunk(500, function ($chunk) use ($out) {
                foreach ($chunk as $t) {
                    fputcsv($out, [$t->paid_at?->format('Y-m-d H:i'), $t->psp_ref, $t->outlet?->name ?? '', $t->cashier?->counter ?? '',
                        config('bangla_qr.channels')[$t->channel] ?? $t->channel, $t->status, $t->amount, $t->mdr_amount, $t->net_amount], ',', '"', '');
                }
            });
            fclose($out);
        }, 'statement-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** @return array{0:\Illuminate\Support\Carbon,1:\Illuminate\Support\Carbon} */
    private function range(Request $request): array
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        $to = $request->filled('to') ? now()->parse($request->query('to')) : now();
        $from = $request->filled('from') ? now()->parse($request->query('from')) : now()->startOfMonth();

        return $from->gt($to) ? [$to, $from] : [$from, $to];
    }
}
