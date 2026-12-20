<?php

namespace App\Http\Controllers\Officer;

use App\Models\Merchant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ApplicationController extends OfficerController
{
    /** My Merchants: every application the officer has lodged, filterable by pipeline stage. */
    public function index(Request $request): View
    {
        $stage = $request->query('stage');
        $term = trim((string) $request->query('q'));

        $all = $this->desk()->merchants($request->user())
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('business_name', 'like', "%{$term}%")->orWhere('merchant_code', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%")->orWhere('nid_no', 'like', "%{$term}%")->orWhere('trade_license_no', 'like', "%{$term}%")
                ->when(preg_match('/^APP-?0*(\d+)$/i', $term, $m), fn ($x) => $x->orWhere('id', (int) $m[1]))))
            ->latest('updated_at')->get();

        $counts = $all->countBy(fn ($m) => $m->stage());
        $rows = $stage && isset(Merchant::STAGES[$stage]) ? $all->filter(fn ($m) => $m->stage() === $stage)->values() : $all;

        return view('officer.merchants.index', [
            'merchants' => $this->paginate($rows, $request),
            'counts' => $counts,
            'total' => $all->count(),
            'stage' => $stage,
        ]);
    }

    /** KYC Review: applications whose documents or field check are still outstanding, oldest first. */
    public function kyc(Request $request): View
    {
        $rows = $this->desk()->merchants($request->user())->oldest()->get()
            ->filter(fn ($m) => in_array($m->stage(), ['submitted', 'doc_check', 'field_visit', 'ready'], true) || $m->status === Merchant::RETURNED)->values();

        return view('officer.kyc.index', ['merchants' => $rows, 'stale' => (int) config('bangla_qr.officer.stale_days')]);
    }

    public function show(Request $request, Merchant $merchant): View
    {
        $this->own($request, $merchant);
        $merchant = $this->desk()->merchants($request->user())->with(['events.user', 'qrCodes', 'visits' => fn ($q) => $q->latest('scheduled_at')])->findOrFail($merchant->id);

        return view('officer.merchants.show', [
            'merchant' => $merchant,
            'stage' => $merchant->stage(),
            'missing' => $merchant->missingForSubmission(),
            'documents' => config('bangla_qr.onboarding.documents'),
            'locked' => in_array($merchant->status, [Merchant::APPROVED, Merchant::SUSPENDED, Merchant::REJECTED], true),
        ]);
    }

    /** The dashboard's quick application. Only a name, category and phone, so the login is a placeholder to be replaced with a real email. */
    public function quick(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:120'],
            'mcc' => ['required', Rule::in(array_keys(config('bangla_qr.mcc')))],
            'phone' => ['required', 'regex:/^[0-9+][0-9 \-]{7,18}$/'],
        ], ['phone.regex' => 'Enter the owner phone number using digits only.']);

        $email = preg_replace('/\D/', '', $data['phone']).Merchant::PLACEHOLDER_EMAIL;

        if (\App\Models\User::where('email', $email)->exists()) {
            return back()->withErrors(['phone' => 'An application with this phone number already exists.'])->withInput();
        }

        $by = $request->user();
        $merchant = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $email, $by) {
            $user = \App\Models\User::create([
                'name' => $data['business_name'].' owner', 'email' => $email, 'phone' => $data['phone'],
                'password' => Str::random(40), 'role' => \App\Models\User::MERCHANT,
            ]);

            $merchant = $user->merchant()->create([
                'business_name' => $data['business_name'], 'business_type' => config('bangla_qr.mcc')[$data['mcc']], 'mcc' => $data['mcc'],
                'phone' => $data['phone'], 'city' => \App\Models\OfficerProfile::for($by)->city,
                'status' => Merchant::DRAFT, 'channel' => 'dashboard', 'onboarded_by' => $by->id,
                'proposed_mdr' => config('bangla_qr.default_mdr'), 'mdr_percent' => config('bangla_qr.default_mdr'),
            ]);
            $merchant->logEvent('onboarded', "Quick application by {$by->name}", $by);

            return $merchant;
        });

        return redirect()->route('officer.onboarding.show', $merchant)
            ->with('status', 'Saved. Collect the documents, complete the owner details and record the field check.');
    }

    public function documents(Request $request, Merchant $merchant): RedirectResponse
    {
        $this->own($request, $merchant);

        if (in_array($merchant->status, [Merchant::APPROVED, Merchant::SUSPENDED, Merchant::REJECTED], true)) {
            return back()->withErrors(['documents' => 'This application is closed.']);
        }

        $keys = array_keys(config('bangla_qr.onboarding.documents'));
        $data = $request->validate(['docs' => ['nullable', 'array'], 'docs.*' => [Rule::in($keys)]]);
        $received = array_fill_keys($data['docs'] ?? [], true);

        $merchant->update(['docs_received' => $received]);
        [$have, $need] = $merchant->docsProgress();
        $merchant->logEvent('documents', "{$have} of {$need} documents collected", $request->user());

        return back()->with('status', "Documents saved: {$have} of {$need} collected.");
    }

    /** Record the outcome of the premises check. A clean result also closes any scheduled field-verification visit. */
    public function field(Request $request, Merchant $merchant): RedirectResponse
    {
        $this->own($request, $merchant);

        if (in_array($merchant->status, [Merchant::APPROVED, Merchant::SUSPENDED, Merchant::REJECTED], true)) {
            return back()->withErrors(['field' => 'This application is closed.']);
        }

        $data = $request->validate(['result' => ['required', 'in:verified,issues'], 'note' => ['required', 'string', 'max:500']]);
        $ok = $data['result'] === 'verified';

        $merchant->update([
            'field_verified_at' => $ok ? now() : null, 'field_verified_by' => $ok ? $request->user()->id : null, 'field_note' => $data['note'],
        ]);
        $merchant->logEvent('field_check', ($ok ? 'Premises verified: ' : 'Issues found: ').$data['note'], $request->user());

        if ($ok) {
            $merchant->visits()->where('officer_id', $request->user()->id)->where('purpose', 'field_verification')->where('status', 'scheduled')
                ->update(['status' => 'done', 'completed_at' => now(), 'outcome' => $data['note']]);
        }

        return back()->with('status', $ok ? 'Field verification recorded.' : 'Issues recorded. The application stays in field verification.');
    }

    /** A rejected application can be corrected and sent again. It goes back to a draft for a fresh decision. */
    public function reopen(Request $request, Merchant $merchant): RedirectResponse
    {
        $this->own($request, $merchant);

        if ($merchant->status !== Merchant::REJECTED) {
            return back()->withErrors(['reopen' => 'Only rejected applications can be reopened.']);
        }

        $merchant->update(['status' => Merchant::DRAFT, 'review_note' => null, 'submitted_at' => null, 'kyc_checks' => null]);
        $merchant->logEvent('reopened', 'Reopened by '.$request->user()->name.' for correction and resubmission', $request->user());

        return redirect()->route('officer.onboarding.show', $merchant)->with('status', 'Reopened as a draft. Fix the details and submit it again.');
    }

    private function paginate($rows, Request $request): LengthAwarePaginator
    {
        $page = max(1, (int) $request->query('page', 1));

        return new LengthAwarePaginator($rows->forPage($page, 15)->values(), $rows->count(), 15, $page, ['path' => $request->url(), 'query' => $request->query()]);
    }
}
