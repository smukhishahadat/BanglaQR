<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\Refund;
use App\Models\Settlement;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $since = now()->subDays(30);
        $sum = fn (string $status, string $col = 'net_amount') => (float) Settlement::where('status', $status)->sum($col);
        $recoverable = Refund::whereIn('status', [Refund::APPROVED, Refund::REFUNDED])->whereNull('settlement_id');

        return view('accounts.dashboard', [
            'settle' => [
                'pending' => [Settlement::where('status', Settlement::PENDING)->count(), $sum(Settlement::PENDING)],
                'approved' => [Settlement::where('status', Settlement::APPROVED)->count(), $sum(Settlement::APPROVED)],
                'held' => [Settlement::where('status', Settlement::HELD)->count(), $sum(Settlement::HELD)],
                'paid30' => (float) Settlement::where('status', Settlement::PAID)->where('paid_at', '>=', $since)->sum('net_amount'),
            ],
            'refund' => [
                'requested' => [Refund::where('status', Refund::REQUESTED)->count(), (float) Refund::where('status', Refund::REQUESTED)->sum('amount')],
                'toPay' => [Refund::where('status', Refund::APPROVED)->count(), (float) Refund::where('status', Refund::APPROVED)->sum('amount')],
                'recoverable' => (float) (clone $recoverable)->sum('merchant_debit'),
                'refunded30' => (float) Refund::where('status', Refund::REFUNDED)->where('refunded_at', '>=', $since)->sum('amount'),
            ],
            'queue' => Settlement::with('merchant')->whereIn('status', [Settlement::PENDING, Settlement::APPROVED])->oldest()->take(5)->get(),
            'requests' => Refund::with(['merchant', 'transaction'])->whereIn('status', [Refund::REQUESTED, Refund::APPROVED])->oldest()->take(5)->get(),
        ]);
    }
}
