<?php

namespace App\Http\Controllers\Customer;

use App\Models\Dispute;
use App\Models\PaymentAccount;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends PortalController
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $profile = $this->profile($request);

        $month = Transaction::successful()->where('customer_id', $user->id)->where('paid_at', '>=', now()->startOfMonth());
        $rows = (clone $month)->with('merchant:id,mcc')->get(['id', 'merchant_id', 'amount']);

        $accounts = $user->paymentAccounts()->orderByDesc('is_default')->orderBy('id')->get();
        $active = $user->disputes()->whereIn('status', Dispute::ACTIVE);

        return view('customer.dashboard', [
            'profile' => $profile,
            'spent' => (float) $rows->sum('amount'),
            'paymentCount' => $rows->count(),
            'merchantCount' => $rows->pluck('merchant_id')->unique()->count(),
            'accounts' => $accounts,
            'wallets' => $accounts->where('type', PaymentAccount::WALLET)->count(),
            'banks' => $accounts->where('type', PaymentAccount::BANK)->count(),
            'openDisputes' => (clone $active)->count(),
            'reviewing' => (clone $active)->where('status', Dispute::UNDER_REVIEW)->count(),
            'categories' => $this->categories($rows),
            'recent' => Transaction::with(['merchant:id,business_name', 'paymentAccount', 'disputes'])->where('customer_id', $user->id)->latest('paid_at')->take(4)->get(),
            'ready' => $accounts->contains(fn ($a) => $a->isActive()) && $profile->hasPin(),
        ]);
    }

    /** Top three categories by spend plus "Other", as whole percentages that add up to 100. */
    private function categories($rows): array
    {
        $map = config('bangla_qr.categories');
        $totals = [];

        foreach ($rows as $r) {
            $label = $map[$r->merchant->mcc] ?? 'Other';
            $totals[$label] = ($totals[$label] ?? 0) + (float) $r->amount;
        }

        $other = $totals['Other'] ?? 0;
        unset($totals['Other']);
        arsort($totals);

        $top = array_slice($totals, 0, 3, true);
        $rest = array_sum(array_slice($totals, 3, null, true)) + $other;
        if ($rest > 0) {
            $top['Other'] = $rest;
        }

        $sum = array_sum($top);
        $out = [];
        foreach ($top as $label => $value) {
            $out[] = ['label' => $label, 'pct' => $sum ? (int) round($value / $sum * 100) : 0, 'amount' => $value];
        }
        if ($out && ($diff = 100 - array_sum(array_column($out, 'pct'))) !== 0) {
            $out[0]['pct'] += $diff;
        }

        return $out;
    }
}
