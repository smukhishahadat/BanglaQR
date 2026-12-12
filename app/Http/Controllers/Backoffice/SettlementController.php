<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\Settlement;
use App\Services\SettlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Settlement lifecycle:  generated (officer/admin) -> pending -> approved -> paid  (approve/pay: accounts or admin)
 *                                                      pending|approved -> held -> (release) -> pending
 */
class SettlementController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');

        return view('backoffice.settlements.index', [
            'settlements' => Settlement::with('merchant')
                ->when($status, fn ($q) => $q->where('status', $status))
                ->latest()
                ->paginate(15)
                ->withQueryString(),
            'status' => $status,
            'merchants' => Merchant::where('status', Merchant::APPROVED)->orderBy('business_name')->get(['id', 'business_name', 'merchant_code']),
        ]);
    }

    public function show(Settlement $settlement): View
    {
        $settlement->load(['merchant', 'generator', 'approver', 'processor']);

        return view('backoffice.settlements.show', [
            'settlement' => $settlement,
            'transactions' => $settlement->transactions()->latest('paid_at')->limit(200)->get(),
            'refunds' => $settlement->refunds()->with('transaction')->get(),
        ]);
    }

    public function generate(Request $request, SettlementService $service): RedirectResponse
    {
        $data = $request->validate([
            'until' => ['required', 'date', 'before_or_equal:today'],
            'merchant_id' => ['nullable', 'exists:merchants,id'],
        ]);

        $created = $service->generateForAll(Carbon::parse($data['until'])->endOfDay(), $data['merchant_id'] ?? null, $request->user()->id);

        return back()->with('status', $created
            ? "{$created} settlement batch(es) created and sent to accounts for approval."
            : 'Nothing to settle for the selected scope (refunds may be carried forward).');
    }

    public function approve(Request $request, Settlement $settlement): RedirectResponse
    {
        if ($settlement->status !== Settlement::PENDING) {
            return back()->withErrors(['action' => 'Only settlements awaiting approval can be approved.']);
        }
        if ($error = $this->blocked($settlement)) {
            return back()->withErrors(['action' => $error]);
        }
        if ((int) $settlement->generated_by === $request->user()->id) {
            return back()->withErrors(['action' => 'You generated this batch, so someone else must approve it.']);
        }

        $settlement->update(['status' => Settlement::APPROVED, 'approved_by' => $request->user()->id, 'approved_at' => now()]);

        return back()->with('status', "Settlement {$settlement->reference} approved for payout.");
    }

    public function hold(Request $request, Settlement $settlement): RedirectResponse
    {
        $data = $request->validate(['hold_reason' => ['required', 'string', 'max:255']]);

        if (! in_array($settlement->status, [Settlement::PENDING, Settlement::APPROVED], true)) {
            return back()->withErrors(['action' => 'Only unpaid settlements can be put on hold.']);
        }

        $settlement->update(['status' => Settlement::HELD, 'hold_reason' => $data['hold_reason'], 'approved_by' => null, 'approved_at' => null]);

        return back()->with('status', "Settlement {$settlement->reference} is on hold.");
    }

    public function release(Settlement $settlement): RedirectResponse
    {
        if ($settlement->status !== Settlement::HELD) {
            return back()->withErrors(['action' => 'This settlement is not on hold.']);
        }

        $settlement->update(['status' => Settlement::PENDING, 'hold_reason' => null]);

        return back()->with('status', 'Hold released. The settlement needs approval again.');
    }

    public function pay(Request $request, Settlement $settlement): RedirectResponse
    {
        $data = $request->validate(['bank_reference' => ['required', 'string', 'max:60']]);

        if ($settlement->status !== Settlement::APPROVED) {
            return back()->withErrors(['bank_reference' => 'Only approved settlements can be paid.']);
        }
        if ($error = $this->blocked($settlement)) {
            return back()->withErrors(['bank_reference' => $error]);
        }

        $settlement->update([
            'status' => Settlement::PAID,
            'bank_reference' => $data['bank_reference'],
            'paid_at' => now(),
            'processed_by' => $request->user()->id,
        ]);

        return back()->with('status', "Settlement {$settlement->reference} marked as paid.");
    }

    /** Payout file for the bank: every approved settlement with the merchant's account details. */
    public function export(): StreamedResponse
    {
        $rows = Settlement::with('merchant')->where('status', Settlement::APPROVED)->orderBy('id')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Settlement', 'Merchant code', 'Merchant', 'Bank', 'Branch', 'Account name', 'Account no', 'Net amount (BDT)'], ',', '"', '');
            foreach ($rows as $s) {
                $m = $s->merchant;
                fputcsv($out, [$s->reference, $m->merchant_code, $m->business_name, $m->bank_name, $m->bank_branch, $m->bank_account_name, $m->bank_account_no, $s->net_amount], ',', '"', '');
            }
            fclose($out);
        }, 'payout-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** Money must not move to a suspended merchant or to an account with no bank details. */
    private function blocked(Settlement $settlement): ?string
    {
        $m = $settlement->merchant;

        if ($m->status === Merchant::SUSPENDED) {
            return 'The merchant is suspended. Put the settlement on hold until the suspension is resolved.';
        }
        if (blank($m->bank_account_no)) {
            return 'The merchant has no bank account on file.';
        }

        return null;
    }
}
