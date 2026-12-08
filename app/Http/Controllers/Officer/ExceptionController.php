<?php

namespace App\Http\Controllers\Officer;

use App\Http\Controllers\Controller;
use App\Services\RiskMonitor;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExceptionController extends Controller
{
    public function index(Request $request, RiskMonitor $risk): View
    {
        $days = in_array((int) $request->query('days'), [7, 14, 30], true) ? (int) $request->query('days') : 7;

        return view('officer.exceptions', [
            'days' => $days,
            'flagged' => $risk->failureRates($days),
            'highValue' => $risk->highValue($days, 100),
        ]);
    }
}
