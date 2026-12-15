<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\Dispute;
use App\Services\RefundService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Customer disputes. Admin, staff, officer and accounts can work them.
 * Upholding one with a refund hands off to the normal refund workflow, where accounts decides it (four-eyes still applies).
 */
class DisputeController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');
        $term = trim((string) $request->query('q'));

        return view('backoffice.disputes.index', [
            'disputes' => Dispute::with(['customer:id,name', 'merchant:id,business_name', 'transaction:id,psp_ref,amount'])
                ->when($status === 'active', fn ($q) => $q->whereIn('status', Dispute::ACTIVE))
                ->when(in_array($status, ['open', 'under_review', 'resolved', 'rejected'], true), fn ($q) => $q->where('status', $status))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('reference', 'like', "%{$term}%")
                    ->orWhereHas('transaction', fn ($t) => $t->where('psp_ref', 'like', "%{$term}%"))
                    ->orWhereHas('merchant', fn ($m) => $m->search($term))
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$term}%"))))
                ->latest()->paginate(15)->withQueryString(),
            'counts' => Dispute::selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
        ]);
    }

    public function show(Dispute $dispute, RefundService $refunds): View
    {
        $dispute->load(['customer', 'merchant', 'transaction.paymentAccount', 'handler', 'refund']);

        return view('backoffice.disputes.show', [
            'dispute' => $dispute,
            'refundable' => $refunds->refundable($dispute->transaction),
        ]);
    }

    public function review(Request $request, Dispute $dispute): RedirectResponse
    {
        if ($dispute->status !== Dispute::OPEN) {
            return back()->withErrors(['action' => 'Only new disputes can be taken into review.']);
        }

        $dispute->update(['status' => Dispute::UNDER_REVIEW, 'handled_by' => $request->user()->id, 'handled_at' => now()]);

        return back()->with('status', 'Dispute is now under review.');
    }

    /** Upheld: ask accounts to refund the customer. */
    public function refund(Request $request, Dispute $dispute, RefundService $refunds): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'note' => ['required', 'string', 'max:500'],
        ]);

        if (! $dispute->isActive()) {
            return back()->withErrors(['action' => 'This dispute is already closed.']);
        }

        try {
            $refund = $refunds->request($dispute->transaction, (float) $data['amount'], "Dispute {$dispute->reference}: {$dispute->reasonLabel()}", $request->user(), 'backoffice');
        } catch (DomainException $e) {
            return back()->withErrors(['amount' => $e->getMessage()])->withInput();
        }

        $dispute->update([
            'status' => Dispute::RESOLVED, 'handled_by' => $request->user()->id, 'handled_at' => now(),
            'resolution_note' => $data['note'], 'refund_id' => $refund->id,
        ]);

        return back()->with('status', "Upheld. Refund {$refund->reference} has gone to accounts for approval.");
    }

    /** Resolved without a refund (e.g. the merchant already made it right). */
    public function resolve(Request $request, Dispute $dispute): RedirectResponse
    {
        return $this->close($request, $dispute, Dispute::RESOLVED, 'Dispute resolved.');
    }

    /** Not upheld. */
    public function reject(Request $request, Dispute $dispute): RedirectResponse
    {
        return $this->close($request, $dispute, Dispute::REJECTED, 'Dispute rejected.');
    }

    private function close(Request $request, Dispute $dispute, string $status, string $message): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);

        if (! $dispute->isActive()) {
            return back()->withErrors(['action' => 'This dispute is already closed.']);
        }

        $dispute->update(['status' => $status, 'handled_by' => $request->user()->id, 'handled_at' => now(), 'resolution_note' => $data['note']]);

        return back()->with('status', $message);
    }
}
