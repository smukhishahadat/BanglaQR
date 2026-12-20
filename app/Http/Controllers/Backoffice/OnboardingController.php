<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Maker side of merchant onboarding (admin and staff).
 * A maker prepares a merchant through the dashboard and submits it; the onboarding manager (checker)
 * approves, sends it back for correction, or rejects it. See Manager\ApplicationController::decide.
 */
class OnboardingController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $status = $request->query('status');

        $base = Merchant::whereNotNull('onboarded_by')
            ->when(! $user->isAdmin(), fn ($q) => $q->where('onboarded_by', $user->id));

        return view('backoffice.onboarding.index', [
            'merchants' => (clone $base)->with(['user', 'onboarder'])
                ->search($request->query('q'))
                ->when($status, fn ($q, $s) => $q->where('status', $s))
                ->latest('updated_at')->paginate(15)->withQueryString(),
            'counts' => (clone $base)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        return view('backoffice.onboarding.form', ['merchant' => null, 'values' => $this->values(null)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $by = $request->user();
        $submit = $request->input('intent') === 'submit';
        $data = $request->validate($this->rules($submit));

        $merchant = DB::transaction(function () use ($data, $by) {
            $user = User::create([
                'name' => $data['owner_name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null,
                'password' => $data['password'], 'role' => User::MERCHANT,
            ]);

            $merchant = $user->merchant()->create($this->merchantFields($data) + [
                'status' => Merchant::DRAFT, 'channel' => 'dashboard', 'onboarded_by' => $by->id,
            ]);
            $merchant->logEvent('onboarded', "Started by {$by->name} through the dashboard", $by);

            return $merchant;
        });

        return $submit
            ? $this->send($merchant, $by, $data['maker_note'] ?? null)
            : $this->saved($merchant, $by, 'Draft saved. Submit it when it is complete.', $data['maker_note'] ?? null);
    }

    public function show(Request $request, Merchant $merchant): View
    {
        $this->owned($request->user(), $merchant);
        $merchant->load(['user', 'onboarder', 'events.user']);

        return view('backoffice.onboarding.show', ['merchant' => $merchant, 'missing' => $merchant->missingForSubmission()]);
    }

    public function edit(Request $request, Merchant $merchant)
    {
        $this->owned($request->user(), $merchant);

        if (! $merchant->isMakerEditable()) {
            return redirect()->route($request->user()->role.'.onboarding.show', $merchant)
                ->withErrors(['edit' => 'Only drafts and applications sent back by the manager can be edited.']);
        }

        return view('backoffice.onboarding.form', ['merchant' => $merchant->load('user'), 'values' => $this->values($merchant)]);
    }

    public function update(Request $request, Merchant $merchant): RedirectResponse
    {
        $by = $request->user();
        $this->owned($by, $merchant);

        if (! $merchant->isMakerEditable()) {
            return back()->withErrors(['edit' => 'Only drafts and applications sent back by the manager can be edited.']);
        }

        $submit = $request->input('intent') === 'submit';
        $data = $request->validate($this->rules($submit, $merchant->user_id, $merchant->hasPlaceholderEmail()));

        DB::transaction(function () use ($merchant, $data, $by) {
            $user = $merchant->user;
            $user->fill(['name' => $data['owner_name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null]);
            if (! empty($data['password'])) {
                $user->password = $data['password'];
            }
            $user->save();

            $merchant->update($this->merchantFields($data));
            $merchant->logEvent('edited', 'Details updated', $by);
        });

        return $submit
            ? $this->send($merchant->fresh(), $by, $data['maker_note'] ?? null)
            : $this->saved($merchant, $by, 'Changes saved.', $data['maker_note'] ?? null);
    }

    /** Draft or returned -> pending. Clears the KYC checks because the data may have changed. */
    public function submit(Request $request, Merchant $merchant): RedirectResponse
    {
        $this->owned($request->user(), $merchant);

        if (! $merchant->isMakerEditable()) {
            return back()->withErrors(['edit' => 'This application is not waiting for you.']);
        }

        return $this->send($merchant, $request->user(), null);
    }

    public function destroy(Request $request, Merchant $merchant): RedirectResponse
    {
        $by = $request->user();
        $this->owned($by, $merchant);

        if ($merchant->status !== Merchant::DRAFT) {
            return back()->withErrors(['edit' => 'Only drafts can be deleted.']);
        }

        $merchant->user->delete();   // cascades to the merchant record and its timeline

        return redirect()->route($by->role.'.onboarding.index')->with('status', 'Draft deleted.');
    }

    private function send(Merchant $merchant, User $by, ?string $note): RedirectResponse
    {
        $missing = $merchant->missingForSubmission();

        if ($missing) {
            return redirect()->route($by->role.'.onboarding.edit', $merchant)
                ->withErrors(['submit' => 'Complete these before submitting: '.implode(', ', $missing).'.']);
        }

        $resubmit = $merchant->status === Merchant::RETURNED;

        $merchant->update([
            'status' => Merchant::PENDING, 'submitted_at' => now(), 'kyc_checks' => null, 'review_note' => null,
        ]);
        $merchant->logEvent(
            $resubmit ? 'resubmitted' : 'submitted',
            $note ?: ($resubmit ? 'Corrections made and resubmitted' : 'Submitted to the onboarding manager'),
            $by
        );

        return redirect()->route($by->role.'.onboarding.show', $merchant)
            ->with('status', $resubmit ? 'Resubmitted to the onboarding manager.' : 'Submitted to the onboarding manager for approval.');
    }

    private function saved(Merchant $merchant, User $by, string $message, ?string $note): RedirectResponse
    {
        if ($note) {
            $merchant->logEvent('note', $note, $by);
        }

        return redirect()->route($by->role.'.onboarding.show', $merchant)->with('status', $message);
    }

    /** Staff only see their own onboardings; admins see all. Only dashboard-onboarded records are in scope. */
    private function owned(User $by, Merchant $merchant): void
    {
        abort_unless($merchant->onboarded_by && ($by->isAdmin() || (int) $merchant->onboarded_by === $by->id), 404);
    }

    private function rules(bool $submit, ?int $ignoreUserId = null, bool $needPassword = false): array
    {
        $need = $submit ? 'required' : 'nullable';
        $min = config('bangla_qr.onboarding.mdr_min');
        $max = config('bangla_qr.onboarding.mdr_max');

        return [
            'owner_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'not_regex:/@pending\.invalid$/i', Rule::unique('users', 'email')->ignore($ignoreUserId)],
            'password' => [$ignoreUserId && ! $needPassword ? 'nullable' : 'required', 'string', 'min:8'],
            'phone' => [$need, 'string', 'max:20'],
            'business_name' => ['required', 'string', 'max:120'],
            'mcc' => ['required', Rule::in(array_keys(config('bangla_qr.mcc')))],
            'trade_license_no' => [$need, 'string', 'max:50'],
            'nid_no' => [$need, 'string', 'max:20'],
            'address' => [$need, 'string', 'max:255'],
            'city' => ['required', 'string', 'max:60'],
            'bank_name' => [$need, 'string', 'max:80'],
            'bank_branch' => ['nullable', 'string', 'max:80'],
            'bank_account_name' => [$need, 'string', 'max:120'],
            'bank_account_no' => [$need, 'string', 'max:40'],
            'proposed_mdr' => ['nullable', 'numeric', "min:{$min}", "max:{$max}"],
            'maker_note' => ['nullable', 'string', 'max:500'],
        ];
    }

    private function merchantFields(array $d): array
    {
        $mdr = $d['proposed_mdr'] ?? config('bangla_qr.default_mdr');

        return [
            'business_name' => $d['business_name'],
            'business_type' => config('bangla_qr.mcc')[$d['mcc']],
            'mcc' => $d['mcc'],
            'phone' => $d['phone'] ?? null,
            'trade_license_no' => $d['trade_license_no'] ?? null,
            'nid_no' => $d['nid_no'] ?? null,
            'address' => $d['address'] ?? null,
            'city' => $d['city'],
            'bank_name' => $d['bank_name'] ?? null,
            'bank_branch' => $d['bank_branch'] ?? null,
            'bank_account_name' => $d['bank_account_name'] ?? null,
            'bank_account_no' => $d['bank_account_no'] ?? null,
            'proposed_mdr' => $mdr,
            'mdr_percent' => $mdr,   // the manager can change this inside the allowed range when approving
        ];
    }

    private function values(?Merchant $m): array
    {
        return [
            'owner_name' => $m?->user->name, 'email' => $m?->user->email,
            'phone' => $m?->phone, 'business_name' => $m?->business_name, 'mcc' => $m?->mcc ?? '5999',
            'trade_license_no' => $m?->trade_license_no, 'nid_no' => $m?->nid_no, 'address' => $m?->address,
            'city' => $m?->city ?? 'Dhaka', 'bank_name' => $m?->bank_name, 'bank_branch' => $m?->bank_branch,
            'bank_account_name' => $m?->bank_account_name, 'bank_account_no' => $m?->bank_account_no,
            'proposed_mdr' => $m?->proposed_mdr ?? config('bangla_qr.default_mdr'),
        ];
    }
}
