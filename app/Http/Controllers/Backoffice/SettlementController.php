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

    public function generate(Request $request, SettlementService $service): RedirectResponse
    {
        $data = $request->validate([
            'until' => ['required', 'date', 'before_or_equal:today'],
            'merchant_id' => ['nullable', 'exists:merchants,id'],
        ]);

        $created = $service->generateForAll(Carbon::parse($data['until'])->endOfDay(), $data['merchant_id'] ?? null);

        return back()->with('status', $created
            ? "{$created} settlement batch(es) created."
            : 'Nothing to settle for the selected scope.');
    }

    public function pay(Request $request, Settlement $settlement): RedirectResponse
    {
        $data = $request->validate(['bank_reference' => ['required', 'string', 'max:60']]);

        if ($settlement->status === Settlement::PAID) {
            return back()->withErrors(['bank_reference' => 'This settlement is already paid.']);
        }

        $settlement->update([
            'status' => Settlement::PAID,
            'bank_reference' => $data['bank_reference'],
            'paid_at' => now(),
            'processed_by' => $request->user()->id,
        ]);

        return back()->with('status', "Settlement {$settlement->reference} marked as paid.");
    }
}
