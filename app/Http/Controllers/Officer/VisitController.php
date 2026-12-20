<?php

namespace App\Http\Controllers\Officer;

use App\Models\FieldVisit;
use App\Models\Merchant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class VisitController extends OfficerController
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $visits = FieldVisit::with('merchant:id,business_name,city,address')->where('officer_id', $user->id);

        return view('officer.visits.index', [
            'upcoming' => (clone $visits)->where('status', 'scheduled')->orderBy('scheduled_at')->get(),
            'past' => (clone $visits)->whereIn('status', ['done', 'cancelled'])->latest('scheduled_at')->take(15)->get(),
            'merchants' => Merchant::where('onboarded_by', $user->id)->where('status', '!=', Merchant::REJECTED)->orderBy('business_name')->get(['id', 'business_name']),
            'preselect' => $request->query('merchant'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'merchant_id' => ['required', Rule::exists('merchants', 'id')->where('onboarded_by', $request->user()->id)],
            'purpose' => ['required', Rule::in(array_keys(config('bangla_qr.visit_purposes')))],
            'scheduled_at' => ['required', 'date', 'after_or_equal:today'],
        ]);

        FieldVisit::create($data + ['officer_id' => $request->user()->id, 'status' => 'scheduled']);

        return back()->with('status', 'Visit scheduled.');
    }

    /** Completing a field-verification visit with a clean result also records the verification on the application. */
    public function complete(Request $request, FieldVisit $visit): RedirectResponse
    {
        $this->mine($request, $visit);
        $data = $request->validate(['result' => ['required', 'in:ok,issues'], 'outcome' => ['required', 'string', 'max:500']]);

        if ($visit->status !== 'scheduled') {
            return back()->withErrors(['visit' => 'This visit is already closed.']);
        }

        $visit->update(['status' => 'done', 'completed_at' => now(), 'outcome' => $data['outcome']]);

        if ($visit->purpose === 'field_verification') {
            $ok = $data['result'] === 'ok';
            $visit->merchant->update([
                'field_verified_at' => $ok ? now() : null, 'field_verified_by' => $ok ? $request->user()->id : null, 'field_note' => $data['outcome'],
            ]);
            $visit->merchant->logEvent('field_check', ($ok ? 'Premises verified: ' : 'Issues found: ').$data['outcome'], $request->user());
        }

        return back()->with('status', 'Visit recorded.');
    }

    public function cancel(Request $request, FieldVisit $visit): RedirectResponse
    {
        $this->mine($request, $visit);

        if ($visit->status === 'scheduled') {
            $visit->update(['status' => 'cancelled']);
        }

        return back()->with('status', 'Visit cancelled.');
    }

    private function mine(Request $request, FieldVisit $visit): void
    {
        abort_unless((int) $visit->officer_id === $request->user()->id, 404);
    }
}
