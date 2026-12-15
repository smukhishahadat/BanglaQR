<?php

namespace App\Http\Controllers\Customer;

use App\Models\Merchant;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Top-bar search: the customer's own payments, and the merchants they have paid or saved. */
class SearchController extends PortalController
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $term = trim((string) $request->query('q'));
        $ready = mb_strlen($term) >= 2;

        $paidIds = Transaction::where('customer_id', $user->id)->select('merchant_id');
        $savedIds = $user->savedMerchants()->select('merchants.id');

        return view('customer.search', [
            'term' => $term,
            'ready' => $ready,
            'payments' => $ready
                ? Transaction::with('merchant:id,business_name')->where('customer_id', $user->id)
                    ->where(fn ($w) => $w->where('psp_ref', 'like', "%{$term}%")->orWhereHas('merchant', fn ($m) => $m->where('business_name', 'like', "%{$term}%")))
                    ->latest('paid_at')->limit(8)->get()
                : collect(),
            'merchants' => $ready
                ? Merchant::where('business_name', 'like', "%{$term}%")->where(fn ($w) => $w->whereIn('id', $paidIds)->orWhereIn('id', $savedIds))->limit(8)->get()
                : collect(),
        ]);
    }
}
