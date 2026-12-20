<?php

namespace App\Http\Controllers\Officer;

use App\Models\OfficerProfile;
use App\Models\QrCode;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends OfficerController
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $desk = $this->desk();

        $now = $desk->monthStats($user, now());
        $last = $desk->monthStats($user, now()->subMonthNoOverflow());
        $kyc = $desk->pendingKyc($user);

        return view('officer.dashboard', [
            'profile' => OfficerProfile::for($user),
            'now' => $now,
            'diff' => $now['applications'] - $last['applications'],
            'kyc' => $kyc,
            'weekQr' => QrCode::where('issued_by', $user->id)->where('created_at', '>=', now()->startOfWeek(\Illuminate\Support\Carbon::SATURDAY))->count(),
            'stages' => $desk->stageCounts($user),
            'applications' => $desk->merchants($user)->latest('updated_at')->take(5)->get(),
            'tasks' => $desk->tasks($user)->take(8),
        ]);
    }
}
