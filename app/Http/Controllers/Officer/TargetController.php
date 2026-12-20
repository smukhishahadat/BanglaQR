<?php

namespace App\Http\Controllers\Officer;

use App\Models\OfficerProfile;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TargetController extends OfficerController
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $months = collect(range(0, 5))->map(fn ($i) => $this->desk()->monthStats($user, now()->startOfMonth()->subMonthsNoOverflow($i)));

        return view('officer.targets', ['profile' => OfficerProfile::for($user), 'months' => $months, 'current' => $months->first()]);
    }
}
