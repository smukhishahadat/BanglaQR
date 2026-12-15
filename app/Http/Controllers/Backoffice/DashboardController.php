<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\Dispute;
use App\Models\Merchant;
use App\Models\QrCode;
use App\Models\Refund;
use App\Models\Settlement;
use App\Models\Transaction;
use App\Services\BanglaQrGenerator;
use App\Services\RiskMonitor;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/** Admin and staff dashboard: period KPIs with change vs the previous period, volume chart, QR preview, alerts. */
class DashboardController extends Controller
{
    public function index(Request $request, RiskMonitor $risk, BanglaQrGenerator $generator): View
    {
        $role = $request->user()->role;
        $days = in_array((int) $request->query('days'), [7, 14, 30], true) ? (int) $request->query('days') : 7;
        $vs = $days === 7 ? 'vs last week' : "vs previous {$days} days";

        $from = now()->subDays($days - 1)->startOfDay();
        $prevFrom = $from->copy()->subDays($days);

        $cur = $this->metrics($from, now());
        $prev = $this->metrics($prevFrom, $from->copy()->subSecond());

        $rate = $cur['attempts'] ? round($cur['ok'] / $cur['attempts'] * 100, 1) : 0.0;
        $prevRate = $prev['attempts'] ? round($prev['ok'] / $prev['attempts'] * 100, 1) : null;

        $newMerchants = Merchant::where('status', Merchant::APPROVED)->where('reviewed_at', '>=', $from)->count();
        $awaitingApproval = Settlement::where('status', Settlement::PENDING)->count();

        $owed = (float) Transaction::successful()->whereNull('settlement_id')->sum('net_amount')
            + (float) Settlement::whereIn('status', [Settlement::PENDING, Settlement::APPROVED, Settlement::HELD])->sum('net_amount')
            - (float) Refund::whereIn('status', [Refund::APPROVED, Refund::REFUNDED])->whereNull('settlement_id')->sum('merchant_debit');

        $rows = Transaction::successful()->where('paid_at', '>=', $from)
            ->selectRaw('DATE(paid_at) as d, sum(amount) as total')->groupBy('d')->pluck('total', 'd');

        $series = collect(range($days - 1, 0))->map(function ($i) use ($rows, $days) {
            $d = now()->subDays($i)->startOfDay();

            return [
                'label' => $days === 7 ? $d->format('D') : $d->format('j'),
                'date' => $d->format('d M'),
                'total' => (float) ($rows[$d->format('Y-m-d')] ?? 0),
            ];
        });

        $qr = Route::has("{$role}.qr.show")
            ? QrCode::with('merchant')->where('type', QrCode::TYPE_STATIC)->where('status', QrCode::ACTIVE)->latest('id')->first()
            : null;

        return view('backoffice.dashboard', [
            'days' => $days,
            'cards' => [
                'volume' => [Money::compact($cur['volume']), ...Money::delta(Money::change($cur['volume'], $prev['volume']), '%', $vs)],
                'transactions' => [number_format($cur['attempts']), ...Money::delta(Money::change($cur['attempts'], $prev['attempts']), '%', $vs)],
                'merchants' => [number_format(Merchant::where('status', Merchant::APPROVED)->count()),
                    $newMerchants > 0 ? "+{$newMerchants} new" : 'No new merchants', $newMerchants > 0 ? 'up' : 'flat'],
                'success' => [number_format($rate, 1).'%', ...Money::delta($prevRate === null ? null : round($rate - $prevRate, 1), ' pts', $vs)],
                'pending' => [Money::compact(max(0, $owed)),
                    $awaitingApproval ? "{$awaitingApproval} batch".($awaitingApproval === 1 ? '' : 'es').' awaiting approval' : 'No batches awaiting approval',
                    $awaitingApproval ? 'warn' : 'flat'],
            ],
            'series' => $series,
            'max' => max(1, $series->max('total')),
            'qr' => $qr,
            'qrSvg' => $qr ? $generator->svg($qr->payload, 260) : null,
            'recent' => Transaction::with(['merchant:id,business_name,merchant_code'])->latest('paid_at')->take(6)->get(),
            'alerts' => $this->alerts($role, $days, $risk),
        ]);
    }

    /** @return array{attempts:int,ok:int,volume:float} */
    private function metrics($from, $to): array
    {
        $r = Transaction::whereBetween('paid_at', [$from, $to])
            ->selectRaw("count(*) as attempts, sum(case when status = 'success' then 1 else 0 end) as ok, sum(case when status = 'success' then amount else 0 end) as volume")
            ->first();

        return ['attempts' => (int) $r->attempts, 'ok' => (int) $r->ok, 'volume' => (float) $r->volume];
    }

    /** @return list<array{0:string,1:string,2:string}> [level ok|warn|bad, text, url] */
    private function alerts(string $role, int $days, RiskMonitor $risk): array
    {
        $plural = fn (int $n, string $one, string $many) => $n.' '.($n === 1 ? $one : $many);
        $out = [];

        if (($n = $risk->failureRates($days)->count()) > 0) {
            $out[] = ['bad', "Failed payment spike at {$n} merchant".($n === 1 ? '' : 's'), route("{$role}.transactions.index", ['status' => 'failed'])];
        }
        if (($n = Merchant::whereIn('status', [Merchant::PENDING, Merchant::INFO_REQUESTED])->count()) > 0) {
            $out[] = ['warn', $plural($n, 'merchant', 'merchants').' awaiting KYC review', route("{$role}.merchants.index", ['status' => 'pending'])];
        }
        if (($n = Settlement::where('status', Settlement::PENDING)->count()) > 0) {
            $out[] = ['warn', $plural($n, 'settlement', 'settlements').' awaiting approval', route("{$role}.settlements.index", ['status' => 'pending'])];
        }
        if (($n = Refund::where('status', Refund::REQUESTED)->count()) > 0) {
            $out[] = ['warn', $plural($n, 'refund request', 'refund requests').' waiting for accounts', route("{$role}.refunds.index", ['status' => 'requested'])];
        }
        if (($n = Dispute::whereIn('status', Dispute::ACTIVE)->count()) > 0) {
            $out[] = ['warn', $plural($n, 'customer dispute', 'customer disputes').' open', route("{$role}.disputes.index", ['status' => 'active'])];
        }
        if (($n = Settlement::where('status', Settlement::PAID)->where('paid_at', '>=', now()->startOfDay())->count()) > 0) {
            $out[] = ['ok', $plural($n, 'settlement batch', 'settlement batches').' paid today', route("{$role}.settlements.index", ['status' => 'paid'])];
        }
        if (($n = QrCode::where('created_at', '>=', now()->startOfDay())->count()) > 0) {
            $out[] = ['ok', $plural($n, 'new QR code', 'new QR codes').' issued today', route("{$role}.qr.index")];
        }

        return $out;
    }
}
