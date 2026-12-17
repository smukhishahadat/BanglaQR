<?php

namespace App\Http\Controllers\MerchantPortal;

use App\Models\QrCode;
use App\Services\BanglaQrGenerator;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends MerchantPortalController
{
    public function index(Request $request, BanglaQrGenerator $generator): View
    {
        $m = $this->merchant($request);
        $outlet = $this->outlet($request);
        $paid = fn () => $this->scoped($m->transactions()->successful(), $request);

        // Today, and yesterday up to the same time of day so an early-morning dashboard is not unfairly "down".
        $rows = $paid()->where('paid_at', '>=', now()->startOfDay())->get(['id', 'amount', 'paid_at']);
        $today = (float) $rows->sum('amount');
        $yesterday = (float) $paid()->whereBetween('paid_at', [now()->subDay()->startOfDay(), now()->subDay()])->sum('amount');

        // Sales by hour, 9am to 5pm at least, wider if there were payments outside that.
        $byHour = $rows->groupBy(fn ($t) => (int) $t->paid_at->format('G'))->map(fn ($g) => (float) $g->sum('amount'));
        $first = min(9, $byHour->keys()->min() ?? 9);
        $last = min(23, max(17, $byHour->keys()->max() ?? 17));
        $series = collect(range($first, $last))->map(function ($h) use ($byHour, $first) {
            $h12 = $h % 12 ?: 12;
            $suffix = ($h === $first || $h === 13) ? ($h < 12 ? 'am' : 'pm') : '';

            return ['label' => $h12.$suffix, 'total' => (float) ($byHour[$h] ?? 0), 'hour' => $h];
        });
        $max = max(1, $series->max('total'));
        $peak = $series->max('total') > 0 ? $series->sortByDesc('total')->first()['hour'] : null;

        $refunds = $m->refunds()->when($outlet, fn ($q) => $q->whereHas('transaction', fn ($t) => $t->where('outlet_id', $outlet->id)));
        $unsettled = fn () => $this->scoped($m->transactions()->successful()->whereNull('settlement_id'), $request);

        $gross = (float) $unsettled()->sum('amount');
        $fees = (float) $unsettled()->sum('mdr_amount');
        $refundDebit = (float) (clone $refunds)->whereIn('status', ['approved', 'refunded'])->whereNull('settlement_id')->sum('merchant_debit');
        $inFlight = $m->settlements()->whereIn('status', ['pending', 'approved', 'held'])->count();

        $qr = QrCode::where('merchant_id', $m->id)->where('type', QrCode::TYPE_STATIC)->where('status', QrCode::ACTIVE)
            ->when($outlet, fn ($q) => $q->where('outlet_id', $outlet->id))->latest('id')->first();

        return view('merchant.dashboard', [
            'merchant' => $m,
            'outlet' => $outlet,
            'today' => $today,
            'count' => $rows->count(),
            'avg' => $rows->count() ? $today / $rows->count() : 0.0,
            'delta' => Money::delta(Money::change($today, $yesterday), '%', 'vs yesterday'),
            'series' => $series,
            'max' => $max,
            'peak' => $peak,
            'refundsWeek' => (clone $refunds)->where('created_at', '>=', now()->startOfWeek(Carbon::SATURDAY))->count(),
            'refundsAwaiting' => (clone $refunds)->where('status', 'requested')->count(),
            'summary' => ['gross' => $gross, 'fees' => $fees, 'refunds' => $refundDebit, 'net' => round($gross - $fees - $refundDebit, 2)],
            'schedule' => config('bangla_qr.settlement.schedule'),
            'inFlight' => $inFlight,
            'accountEnd' => $m->bank_account_no ? substr($m->bank_account_no, -4) : null,
            'qr' => $qr,
            'qrSvg' => $qr ? $generator->svg($qr->payload, 170) : null,
            'recent' => $this->scoped($m->transactions(), $request)->with('cashier:id,counter,name')->latest('paid_at')->take(5)->get(),
        ]);
    }
}
