<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\Settlement;
use App\Models\Transaction;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $success = Transaction::successful();
        $since = now()->subDays(29)->startOfDay();

        $days = collect(range(6, 0))->map(fn ($i) => now()->subDays($i)->startOfDay());
        $byDay = Transaction::successful()
            ->where('paid_at', '>=', $days->first())
            ->get(['amount', 'paid_at'])
            ->groupBy(fn ($t) => $t->paid_at->format('Y-m-d'));

        $series = $days->map(fn ($d) => [
            'label' => $d->format('D'),
            'date' => $d->format('d M'),
            'total' => (float) ($byDay[$d->format('Y-m-d')] ?? collect())->sum('amount'),
        ]);

        return view('backoffice.dashboard', [
            'stats' => [
                'merchants' => Merchant::where('status', Merchant::APPROVED)->count(),
                'pending' => Merchant::where('status', Merchant::PENDING)->count(),
                'today' => (float) (clone $success)->where('paid_at', '>=', now()->startOfDay())->sum('amount'),
                'volume30' => (float) (clone $success)->where('paid_at', '>=', $since)->sum('amount'),
                'mdr30' => (float) (clone $success)->where('paid_at', '>=', $since)->sum('mdr_amount'),
                'pendingSettlements' => Settlement::where('status', Settlement::PENDING)->count(),
                'unsettled' => (float) Transaction::successful()->whereNull('settlement_id')->sum('net_amount'),
            ],
            'series' => $series,
            'max' => max(1, $series->max('total')),
            'pendingMerchants' => Merchant::where('status', Merchant::PENDING)->latest()->take(6)->get(),
            'recent' => Transaction::with('merchant')->latest('paid_at')->take(8)->get(),
        ]);
    }
}
