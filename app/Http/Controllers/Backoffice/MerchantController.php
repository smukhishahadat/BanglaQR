<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\Transaction;
use App\Services\PaymentService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MerchantController extends Controller
{
    /** action => [allowed current statuses, new status, admin only] */
    private const TRANSITIONS = [
        'approve' => [Merchant::OPEN, Merchant::APPROVED, false],
        'reject' => [Merchant::OPEN, Merchant::REJECTED, false],
        'suspend' => [[Merchant::APPROVED], Merchant::SUSPENDED, true],
        'reactivate' => [[Merchant::SUSPENDED], Merchant::APPROVED, true],
    ];

    public function index(Request $request): View
    {
        $status = $request->query('status');

        $merchants = Merchant::with('user')
            ->search($request->query('q'))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($request->query('assigned') === 'me', fn ($q) => $q->where('assigned_to', $request->user()->id))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('backoffice.merchants.index', [
            'merchants' => $merchants,
            'counts' => Merchant::selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
            'status' => $status,
        ]);
    }

    public function show(Merchant $merchant): View
    {
        $merchant->load(['user', 'reviewer']);

        return view('backoffice.merchants.show', [
            'merchant' => $merchant,
            'totals' => [
                'volume' => (float) $merchant->transactions()->successful()->sum('amount'),
                'mdr' => (float) $merchant->transactions()->successful()->sum('mdr_amount'),
                'unsettled' => (float) $merchant->transactions()->successful()->whereNull('settlement_id')->sum('net_amount'),
            ],
            'qrCodes' => $merchant->qrCodes()->latest()->take(10)->get(),
            'transactions' => $merchant->transactions()->latest('paid_at')->take(10)->get(),
            'canSimulate' => config('bangla_qr.allow_simulation') && $merchant->isApproved(),
        ]);
    }

    public function review(Request $request, Merchant $merchant): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(self::TRANSITIONS))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        [$from, $to, $adminOnly] = self::TRANSITIONS[$data['action']];

        abort_if($adminOnly && ! $request->user()->isAdmin(), 403, 'Only an administrator can do this.');

        if (! in_array($merchant->status, $from, true)) {
            return back()->withErrors(['action' => "Cannot {$data['action']} a merchant that is {$merchant->status}."]);
        }

        if (in_array($data['action'], ['reject', 'suspend'], true) && blank($data['note'] ?? null)) {
            return back()->withErrors(['note' => 'A reason is required.'])->withInput();
        }

        $merchant->update([
            'status' => $to,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => $data['note'] ?? null,
        ]);

        $merchant->logEvent($to, $data['note'] ?? null, $request->user());

        return back()->with('status', "Merchant {$merchant->business_name} is now {$to}.");
    }

    public function updateMdr(Request $request, Merchant $merchant): RedirectResponse
    {
        $data = $request->validate(['mdr_percent' => ['required', 'numeric', 'min:0', 'max:10']]);

        $merchant->update($data);

        return back()->with('status', 'MDR updated. It applies to new transactions only.');
    }

    /** Demo helper: post a fake PSP notification so the flow can be exercised without a switch. */
    public function simulate(Request $request, Merchant $merchant, PaymentService $payments): RedirectResponse
    {
        abort_unless(config('bangla_qr.allow_simulation'), 404);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'max:500000'],
            'channel' => ['required', Rule::in(array_keys(config('bangla_qr.channels')))],
            'qr_code_id' => ['nullable', 'integer'],
            'status' => ['required', Rule::in([Transaction::SUCCESS, Transaction::FAILED])],
        ]);

        $qr = $data['qr_code_id'] ? $merchant->qrCodes()->find($data['qr_code_id']) : null;

        try {
            $payments->record($merchant, [
                'psp_ref' => 'SIM'.strtoupper(Str::random(12)),
                'amount' => $data['amount'],
                'channel' => $data['channel'],
                'status' => $data['status'],
                'qr_reference' => $qr?->type === 'dynamic' ? $qr->reference : null,
                'qr_code_id' => $qr?->id,
                'payer_name' => 'Demo Payer',
                'payer_account' => '01'.random_int(300000000, 999999999),
            ]);
        } catch (DomainException $e) {
            return back()->withErrors(['simulate' => $e->getMessage()]);
        }

        return back()->with('status', 'Simulated payment recorded.');
    }
}
