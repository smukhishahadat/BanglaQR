<?php

namespace App\Http\Controllers\Officer;

use Illuminate\Http\Request;
use Illuminate\View\View;

/** Top-bar search across the officer's own applications: name, application number, NID, phone, trade licence. */
class SearchController extends OfficerController
{
    public function __invoke(Request $request): View
    {
        $term = trim((string) $request->query('q'));
        $ready = mb_strlen($term) >= 2;

        return view('officer.search', [
            'term' => $term,
            'ready' => $ready,
            'merchants' => $ready
                ? $this->desk()->merchants($request->user())->where(fn ($w) => $w->where('business_name', 'like', "%{$term}%")->orWhere('merchant_code', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")->orWhere('nid_no', 'like', "%{$term}%")->orWhere('trade_license_no', 'like', "%{$term}%")
                    ->when(preg_match('/^APP-?0*(\d+)$/i', $term, $m), fn ($x) => $x->orWhere('id', (int) $m[1])))->limit(12)->get()
                : collect(),
        ]);
    }
}
