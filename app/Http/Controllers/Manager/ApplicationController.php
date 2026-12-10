<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ApplicationController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status', 'open');
        $assigned = $request->query('assigned');

        $merchants = Merchant::with(['user', 'assignee', 'onboarder'])
            ->where('status', '!=', Merchant::DRAFT)   // drafts are invisible until the maker submits
            ->search($request->query('q'))
            ->when($status === 'open', fn ($q) => $q->open())
            ->when(in_array($status, ['pending', 'info_requested', 'returned', 'approved', 'rejected', 'suspended'], true), fn ($q) => $q->where('status', $status))
            ->when($assigned === 'unassigned', fn ($q) => $q->whereNull('assigned_to'))
            ->when(ctype_digit((string) $assigned), fn ($q) => $q->where('assigned_to', (int) $assigned))
            ->oldest()
            ->paginate(20)
            ->withQueryString();

        return view('manager.applications.index', [
            'merchants' => $merchants,
            'status' => $status,
            'assigned' => $assigned,
            'staff' => $this->staff(),
            'counts' => Merchant::where('status', '!=', Merchant::DRAFT)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
            'sla' => config('bangla_qr.onboarding.sla_hours'),
        ]);
    }

    public function show(Merchant $merchant): View
    {
        abort_if($merchant->status === Merchant::DRAFT, 404);

        $merchant->load(['user', 'assignee', 'reviewer', 'onboarder', 'events.user']);

        return view('manager.applications.show', [
            'merchant' => $merchant,
            'staff' => $this->staff(),
            'kyc' => config('bangla_qr.onboarding.kyc'),
            'checks' => $merchant->kyc_checks ?? [],
            'mdrMin' => config('bangla_qr.onboarding.mdr_min'),
            'mdrMax' => config('bangla_qr.onboarding.mdr_max'),
        ]);
    }

    public function assign(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:merchants,id'],
            'staff_id' => $this->staffRule(),
        ], ['ids.required' => 'Select at least one application.']);

        $count = $this->assignTo(Merchant::open()->whereIn('id', $data['ids'])->get(), $data['staff_id'] ?? null, $request->user());

        return back()->with('status', "{$count} application(s) updated.");
    }

    public function assignOne(Request $request, Merchant $merchant): RedirectResponse
    {
        $data = $request->validate(['staff_id' => $this->staffRule()]);

        $this->assignTo(collect([$merchant]), $data['staff_id'] ?? null, $request->user());

        return back()->with('status', 'Assignment updated.');
    }

    public function kyc(Request $request, Merchant $merchant): RedirectResponse
    {
        $keys = array_keys(config('bangla_qr.onboarding.kyc'));
        $data = $request->validate(['checks' => ['nullable', 'array'], 'checks.*' => [Rule::in($keys)]]);

        $checks = collect($keys)->mapWithKeys(fn ($k) => [$k => in_array($k, $data['checks'] ?? [], true)])->all();
        $merchant->update(['kyc_checks' => $checks]);
        $merchant->logEvent('kyc', "KYC checklist: {$merchant->kycPassed()} of {$merchant->kycTotal()} verified", $request->user());

        return back()->with('status', 'KYC checklist saved.');
    }

    public function note(Request $request, Merchant $merchant): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);

        $merchant->logEvent('note', $data['note'], $request->user());

        return back()->with('status', 'Note added to the timeline.');
    }

    public function decide(Request $request, Merchant $merchant): RedirectResponse
    {
        $min = config('bangla_qr.onboarding.mdr_min');
        $max = config('bangla_qr.onboarding.mdr_max');

        $data = $request->validate([
            'action' => ['required', Rule::in(['approve', 'reject', 'request_info', 'return'])],
            'note' => ['nullable', 'string', 'max:500'],
            'mdr_percent' => ['nullable', 'numeric', "min:{$min}", "max:{$max}"],
        ]);

        if (! $merchant->isOpen()) {
            return back()->withErrors(['action' => 'This application is already '.str_replace('_', ' ', $merchant->status).'.']);
        }

        if ($merchant->status === Merchant::RETURNED) {
            return back()->withErrors(['action' => 'This application is back with the maker. It returns to your queue when they resubmit it.']);
        }

        $by = $request->user();

        if ((int) $merchant->onboarded_by === $by->id) {
            return back()->withErrors(['action' => 'You onboarded this merchant, so someone else must decide it.']);
        }

        $dashboard = $merchant->isDashboardOnboarded();

        if ($data['action'] === 'return' && ! $dashboard) {
            return back()->withErrors(['action' => 'Only dashboard-onboarded applications can be sent back to a maker. Request information from the merchant instead.']);
        }
        if ($data['action'] === 'request_info' && $dashboard) {
            return back()->withErrors(['action' => 'This application was prepared by a maker. Send it back to them instead.']);
        }

        $note = trim((string) ($data['note'] ?? '')) ?: null;

        switch ($data['action']) {
            case 'approve':
                if (! $merchant->kycComplete()) {
                    return back()->withErrors(['action' => 'Complete every KYC check before approving.'])->withInput();
                }
                if (! isset($data['mdr_percent'])) {
                    return back()->withErrors(['mdr_percent' => 'Set the MDR to grant.'])->withInput();
                }
                $merchant->update([
                    'status' => Merchant::APPROVED, 'mdr_percent' => $data['mdr_percent'],
                    'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => $note,
                ]);
                $merchant->logEvent('approved', "Approved at {$data['mdr_percent']}% MDR".($note ? ": {$note}" : ''), $by);
                $msg = 'Merchant approved. They can now issue QR codes.';
                break;

            case 'reject':
                if (! $note) {
                    return back()->withErrors(['note' => 'A reason is required to reject.'])->withInput();
                }
                $merchant->update(['status' => Merchant::REJECTED, 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => $note]);
                $merchant->logEvent('rejected', $note, $by);
                $msg = 'Application rejected.';
                break;

            case 'return':
                if (! $note) {
                    return back()->withErrors(['note' => 'Tell the maker what to correct.'])->withInput();
                }
                $merchant->update(['status' => Merchant::RETURNED, 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => $note]);
                $merchant->logEvent('returned', $note, $by);
                $msg = 'Sent back to '.($merchant->onboarder?->name ?? 'the maker').' for correction.';
                break;

            default: // request_info
                if (! $note) {
                    return back()->withErrors(['note' => 'Tell the merchant what you need.'])->withInput();
                }
                $merchant->update(['status' => Merchant::INFO_REQUESTED, 'review_note' => $note]);
                $merchant->logEvent('info_requested', $note, $by);
                $msg = 'Information requested. The merchant sees your message on their dashboard.';
        }

        return back()->with('status', $msg);
    }

    private function staff(): Collection
    {
        return User::where('role', User::STAFF)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }

    private function staffRule(): array
    {
        return ['nullable', 'integer', Rule::exists('users', 'id')->where(fn ($q) => $q->where('role', User::STAFF)->where('is_active', true))];
    }

    private function assignTo(Collection $merchants, ?int $staffId, User $by): int
    {
        $staff = $staffId ? User::find($staffId) : null;

        foreach ($merchants as $m) {
            $m->update(['assigned_to' => $staff?->id, 'assigned_at' => $staff ? now() : null]);
            $m->logEvent('assigned', $staff ? "Assigned to {$staff->name}" : 'Unassigned', $by);
        }

        return $merchants->count();
    }
}
