<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\QrCode;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The top-bar search: merchants, QR codes and transactions in one place. */
class SearchController extends Controller
{
    public function __invoke(Request $request): View
    {
        $term = trim((string) $request->query('q'));
        $ready = mb_strlen($term) >= 2;

        $qr = collect();
        if ($ready) {
            $qr = QrCode::with('merchant:id,business_name,merchant_code')->where(function ($w) use ($term) {
                $w->where('label', 'like', "%{$term}%")->orWhere('reference', 'like', "%{$term}%")
                    ->orWhere('external_ref', 'like', "%{$term}%")->orWhere('public_id', 'like', "%{$term}%");
                if (preg_match('/^BQR-?0*(\d+)$/i', $term, $m)) {
                    $w->orWhere('id', (int) $m[1]);
                }
            })->latest('id')->limit(8)->get();
        }

        return view('backoffice.search', [
            'term' => $term,
            'ready' => $ready,
            'merchants' => $ready ? Merchant::search($term)->limit(8)->get() : collect(),
            'qrs' => $qr,
            'transactions' => $ready
                ? Transaction::with('merchant:id,business_name')->where(fn ($w) => $w->where('psp_ref', 'like', "%{$term}%")->orWhere('payer_account', 'like', "%{$term}%"))->latest('paid_at')->limit(8)->get()
                : collect(),
        ]);
    }
}
