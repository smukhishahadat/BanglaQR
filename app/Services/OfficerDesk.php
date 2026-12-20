<?php

namespace App\Services;

use App\Models\FieldVisit;
use App\Models\Merchant;
use App\Models\OfficerProfile;
use App\Models\QrCode;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Everything an Acquiring Officer's dashboard, targets and task list are computed from. */
class OfficerDesk
{
    public const BOXES = ['submitted', 'doc_check', 'field_visit', 'with_manager', 'approved', 'qr_issued'];

    /** The officer's own applications, with the QR flag the stage needs. */
    public function merchants(User $officer): Builder
    {
        return Merchant::where('onboarded_by', $officer->id)->withExists('qrCodes as has_qr')->with('user:id,name,email,phone');
    }

    /** @return array<string,int> merchants per pipeline box ("ready to submit" is counted with "with manager") */
    public function stageCounts(User $officer): array
    {
        $counts = array_fill_keys(self::BOXES, 0);

        foreach ($this->merchants($officer)->get() as $m) {
            $stage = $m->stage() === 'ready' ? 'with_manager' : $m->stage();
            if (isset($counts[$stage])) {
                $counts[$stage]++;
            }
        }

        return $counts;
    }

    /**
     * Applications, approvals and QR codes in a month, plus progress against the target and commission earned.
     * Approval rate is approvals decided this month over applications lodged this month, capped at 100%.
     */
    public function monthStats(User $officer, Carbon $month): array
    {
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $profile = OfficerProfile::for($officer);
        $own = fn () => Merchant::where('onboarded_by', $officer->id);

        $applications = $own()->whereBetween('created_at', [$start, $end])->count();
        $approvals = $own()->whereIn('status', [Merchant::APPROVED, Merchant::SUSPENDED])->whereBetween('reviewed_at', [$start, $end])->count();
        $qr = QrCode::where('issued_by', $officer->id)->whereBetween('created_at', [$start, $end])->count();
        $target = (int) $profile->monthly_target;

        return [
            'month' => $start,
            'applications' => $applications,
            'approvals' => $approvals,
            'qr' => $qr,
            'rate' => $applications ? min(100, (int) round($approvals / $applications * 100)) : 0,
            'target' => $target,
            'progress' => $target ? min(100, (int) round($approvals / $target * 100)) : null,
            'commission' => round($approvals * (float) $profile->commission_per_approval + $qr * (float) $profile->commission_per_qr, 2),
        ];
    }

    /** Applications whose KYC work is not finished, and how many of those have waited more than the stale limit. */
    public function pendingKyc(User $officer): array
    {
        $cutoff = now()->subDays((int) config('bangla_qr.officer.stale_days'));
        $open = $this->merchants($officer)->get()->filter(fn ($m) => in_array($m->stage(), ['submitted', 'doc_check', 'field_visit'], true));

        return ['count' => $open->count(), 'stale' => $open->filter(fn ($m) => $m->created_at->lt($cutoff))->count()];
    }

    /** @return Collection<int, array{0:string,1:string,2:string}> [tone bad|warn|ok, text, url], most urgent first */
    public function tasks(User $officer): Collection
    {
        $merchants = $this->merchants($officer)->get();
        $cutoff = now()->subDays((int) config('bangla_qr.officer.stale_days'));
        $url = fn (Merchant $m) => route('officer.onboarding.show', $m);
        $tasks = collect();

        foreach ($merchants as $m) {
            $stage = $m->stage();

            if ($m->status === Merchant::RETURNED) {
                $tasks->push(['bad', "Fix {$m->business_name}: the manager sent it back", $url($m)]);
            } elseif ($stage === 'doc_check' || ($stage === 'submitted' && $m->status !== Merchant::DRAFT)) {
                $tasks->push(['bad', 'Collect missing '.$m->firstMissingDocument()." – {$m->business_name}", $url($m)]);
            }
        }

        $visits = FieldVisit::with('merchant:id,business_name,city,address')->where('officer_id', $officer->id)->where('status', 'scheduled')
            ->whereBetween('scheduled_at', [now()->startOfDay(), now()->endOfDay()])->orderBy('scheduled_at')->get();
        foreach ($visits as $v) {
            $where = $v->merchant->address ?: $v->merchant->city;
            $tasks->push(['warn', "{$v->purposeLabel()} {$v->scheduled_at->format('H:i')} – {$v->merchant->business_name}, {$where}", route('officer.visits.index')]);
        }

        foreach ($merchants->filter(fn ($m) => $m->stage() === 'ready' && $m->status === Merchant::DRAFT) as $m) {
            $tasks->push(['warn', "Submit {$m->business_name} to the manager", $url($m)]);
        }

        foreach ($merchants->filter(fn ($m) => $m->stage() === 'approved') as $m) {
            $tasks->push(['ok', "Issue QR and deliver stand – {$m->business_name}", route('officer.qr.index')]);
        }

        $undelivered = QrCode::with('merchant:id,business_name')->where('issued_by', $officer->id)->whereNull('delivered_at')->get();
        foreach ($undelivered as $qr) {
            $tasks->push(['ok', "Deliver the QR stand – {$qr->merchant->business_name}", route('officer.qr.show', $qr)]);
        }

        $stale = $merchants->filter(fn ($m) => in_array($m->stage(), ['submitted', 'doc_check', 'field_visit', 'with_manager'], true) && $m->created_at->lt($cutoff))->count();
        if ($stale > 0) {
            $tasks->push(['ok', "Follow up {$stale} application".($stale === 1 ? '' : 's').' older than '.config('bangla_qr.officer.stale_days').' days', route('officer.kyc.index')]);
        }

        $order = ['bad' => 0, 'warn' => 1, 'ok' => 2];

        return $tasks->sortBy(fn ($t) => $order[$t[0]])->values();
    }
}
