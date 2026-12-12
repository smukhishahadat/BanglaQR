<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\Refund;
use App\Models\Transaction;
use App\Services\RefundService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Refunds in the back office. Admin, staff, officer and accounts can list and raise refunds;
 * only accounts and admin can decide and complete them (those routes exist only for those panels).
 */
class RefundController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');

        $refunds = Refund::with(['merchant', 'transaction', 'requester'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($request->query('q'), fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('reference', 'like', "%{$term}%")
                ->orWhereHas('transaction', fn ($t) => $t->where('psp_ref', 'like', "%{$term}%"))
                ->orWhereHas('merchant', fn ($m) => $m->search($term))))
            ->latest()->paginate(15)->withQueryString();

        return view('backoffice.refunds.index', [
            'refunds' => $refunds,
            'status' => $status,
            'counts' => Refund::selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
        ]);
    }

    public function create(Request $request, RefundService $service): View
    {
        $txn = null;
        $lookupError = null;

        if ($ref = trim((string) $request->query('reference'))) {
            $txn = Transaction::with('merchant')->where('psp_ref', $ref)->first();
            $lookupError = $txn ? null : "No payment found with reference {$ref}.";
        }

        return view('backoffice.refunds.create', [
            'txn' => $txn,
            'lookupError' => $lookupError,
            'refundable' => $txn ? $service->refundable($txn) : 0,
        ]);
    }

    public function store(Request $request, RefundService $service): RedirectResponse
    {
        $data = $request->validate([
            'transaction_id' => ['required', 'exists:transactions,id'],
            'amount' => ['required', 'numeric', 'min:1'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $refund = $service->request(Transaction::findOrFail($data['transaction_id']), (float) $data['amount'], $data['reason'], $request->user(), 'backoffice');
        } catch (DomainException $e) {
            return back()->withErrors(['amount' => $e->getMessage()])->withInput();
        }

        return redirect()->route($request->user()->role.'.refunds.index')
            ->with('status', "Refund {$refund->reference} raised. Accounts will review it.");
    }

    public function show(Refund $refund): View
    {
        $refund->load(['merchant', 'transaction', 'requester', 'decider', 'refunder', 'settlement']);

        return view('backoffice.refunds.show', ['refund' => $refund]);
    }

    public function decide(Request $request, Refund $refund, RefundService $service): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:approve,reject'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $service->decide($refund, $data['action'], $request->user(), $data['note'] ?? null);
        } catch (DomainException $e) {
            return back()->withErrors(['action' => $e->getMessage()])->withInput();
        }

        return back()->with('status', $data['action'] === 'approve'
            ? 'Refund approved. It will be recovered from the merchant\'s next settlement.'
            : 'Refund rejected.');
    }

    public function complete(Request $request, Refund $refund, RefundService $service): RedirectResponse
    {
        $data = $request->validate(['psp_refund_ref' => ['required', 'string', 'max:64']]);

        try {
            $service->complete($refund, $data['psp_refund_ref'], $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['psp_refund_ref' => $e->getMessage()]);
        }

        return back()->with('status', 'Marked as refunded to the payer.');
    }
}
