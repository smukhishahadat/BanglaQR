<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\User;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $sla = config('bangla_qr.onboarding.sla_hours');
        $since = now()->subDays(29)->startOfDay();

        $open = Merchant::open()->get(['id', 'status', 'assigned_to', 'created_at']);
        $aging = [
            'Under 24 hours' => $open->filter(fn ($m) => $m->created_at->gt(now()->subHours(24)))->count(),
            '24 hours to SLA' => $open->filter(fn ($m) => $m->created_at->lte(now()->subHours(24)) && $m->created_at->gt(now()->subHours($sla)))->count(),
            'Past SLA' => $open->filter(fn ($m) => $m->created_at->lte(now()->subHours($sla)))->count(),
        ];

        $decided = Merchant::whereIn('status', [Merchant::APPROVED, Merchant::REJECTED, Merchant::SUSPENDED])
            ->where('reviewed_at', '>=', $since)->get(['status', 'created_at', 'reviewed_at']);
        $approved = $decided->where('status', Merchant::APPROVED)->count();
        $rejected = $decided->where('status', Merchant::REJECTED)->count();

        return view('manager.dashboard', [
            'sla' => $sla,
            'stats' => [
                'open' => $open->count(),
                'unassigned' => $open->whereNull('assigned_to')->count(),
                'overdue' => $aging['Past SLA'],
                'info' => $open->where('status', Merchant::INFO_REQUESTED)->count(),
                'approved' => $approved,
                'rejected' => $rejected,
                'rate' => ($approved + $rejected) ? round($approved / ($approved + $rejected) * 100) : null,
                'hours' => $decided->isNotEmpty()
                    ? round($decided->avg(fn ($m) => abs($m->created_at->diffInHours($m->reviewed_at))), 1) : null,
            ],
            'aging' => $aging,
            'agingMax' => max(1, max($aging)),
            'workload' => User::where('role', User::STAFF)->where('is_active', true)
                ->withCount(['assignedMerchants as open_count' => fn ($q) => $q->open()])->orderBy('name')->get(),
            'oldest' => Merchant::open()->with('assignee')->oldest()->take(8)->get(),
        ]);
    }
}
