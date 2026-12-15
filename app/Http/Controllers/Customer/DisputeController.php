<?php

namespace App\Http\Controllers\Customer;

use App\Models\Dispute;
use App\Models\Transaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DisputeController extends PortalController
{
    public function index(Request $request): View
    {
        return view('customer.disputes.index', [
            'disputes' => $request->user()->disputes()->with(['transaction', 'merchant:id,business_name', 'refund'])->latest()->paginate(15),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $txn = $this->payment($request, (int) $request->query('payment'));

        if ($error = $this->blocked($txn)) {
            return redirect()->route('customer.payments.show', $txn)->withErrors(['dispute' => $error]);
        }

        return view('customer.disputes.create', ['payment' => $txn->load('merchant')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'transaction_id' => ['required', 'integer'],
            'reason' => ['required', Rule::in(array_keys(config('bangla_qr.dispute_reasons')))],
            'details' => ['nullable', 'string', 'max:1000'],
        ]);

        $txn = $this->payment($request, (int) $data['transaction_id']);

        if ($error = $this->blocked($txn)) {
            return redirect()->route('customer.payments.show', $txn)->withErrors(['dispute' => $error]);
        }

        $dispute = Dispute::create([
            'reference' => 'DSP-'.now()->format('ymd').'-'.strtoupper(Str::random(6)),
            'transaction_id' => $txn->id,
            'user_id' => $request->user()->id,
            'merchant_id' => $txn->merchant_id,
            'reason' => $data['reason'],
            'details' => $data['details'] ?? null,
            'status' => Dispute::OPEN,
        ]);

        return redirect()->route('customer.disputes.show', $dispute)->with('status', 'Dispute raised. We will review it and update you here.');
    }

    public function show(Request $request, Dispute $dispute): View
    {
        abort_unless((int) $dispute->user_id === $request->user()->id, 404);

        return view('customer.disputes.show', ['dispute' => $dispute->load(['transaction', 'merchant', 'refund'])]);
    }

    private function payment(Request $request, int $id): Transaction
    {
        return Transaction::where('customer_id', $request->user()->id)->with('disputes')->findOrFail($id);
    }

    private function blocked(Transaction $txn): ?string
    {
        if ($txn->status !== Transaction::SUCCESS) {
            return 'Only completed payments can be disputed.';
        }
        if ($txn->paid_at->lt(now()->subDays((int) config('bangla_qr.customer.dispute_window_days')))) {
            return 'Disputes must be raised within '.config('bangla_qr.customer.dispute_window_days').' days of the payment.';
        }
        if ($txn->disputes->contains(fn ($d) => $d->isActive())) {
            return 'There is already an open dispute on this payment.';
        }

        return null;
    }
}
