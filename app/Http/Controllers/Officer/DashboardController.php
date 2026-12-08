<?php

namespace App\Http\Controllers\Officer;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\Settlement;
use App\Models\Transaction;
use App\Services\RiskMonitor;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(RiskMonitor $risk): View
    {
        $today = now()->startOfDay();
        $week = Transaction::where('paid_at', '>=', now()->subDays(6)->startOfDay());
        $attempts = (clone $week)->count();
        $failed = (clone $week)->where('status', Transaction::FAILED)->count();
        $pendingPayouts = Settlement::where('status', Settlement::PENDING);

        return view('officer.dashboard', [
            'stats' => [
                'today' => (float) Transaction::successful()->where('paid_at', '>=', $today)->sum('amount'),
                'count' => Transaction::successful()->where('paid_at', '>=', $today)->count(),
                'failRate' => $attempts ? round($failed / $attempts * 100, 1) : 0.0,
                'unsettled' => (float) Transaction::successful()->whereNull('settlement_id')->sum('net_amount'),
                'payoutCount' => (clone $pendingPayouts)->count(),
                'payoutNet' => (float) (clone $pendingPayouts)->sum('net_amount'),
                'suspended' => Merchant::where('status', Merchant::SUSPENDED)->count(),
            ],
            'flagged' => $risk->failureRates(7),
            'highValue' => $risk->highValue(7),
            'payouts' => Settlement::with('merchant')->where('status', Settlement::PENDING)->oldest()->take(5)->get(),
        ]);
    }
}
