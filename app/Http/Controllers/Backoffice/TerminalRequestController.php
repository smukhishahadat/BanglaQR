<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\TerminalRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Fulfilment of the QR stands, soundboxes and POS terminals that Acquiring Officers ask for. Admin and staff. */
class TerminalRequestController extends Controller
{
    /** current status => statuses it may move to */
    private const FLOW = ['requested' => ['approved', 'rejected'], 'approved' => ['dispatched', 'rejected'], 'dispatched' => ['delivered']];

    public function index(Request $request): View
    {
        $status = $request->query('status');

        return view('backoffice.terminals.index', [
            'requests' => TerminalRequest::with(['merchant:id,business_name,city,address', 'requester:id,name'])
                ->when(in_array($status, TerminalRequest::STATUSES, true), fn ($q) => $q->where('status', $status))
                ->latest()->paginate(15)->withQueryString(),
            'counts' => TerminalRequest::selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
            'flow' => self::FLOW,
        ]);
    }

    public function update(Request $request, TerminalRequest $terminalRequest): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:approved,dispatched,delivered,rejected'],
            'note' => [$request->input('status') === 'rejected' ? 'required' : 'nullable', 'string', 'max:255'],
        ]);

        if (! in_array($data['status'], self::FLOW[$terminalRequest->status] ?? [], true)) {
            return back()->withErrors(['status' => "A {$terminalRequest->status} request cannot be marked {$data['status']}."]);
        }

        $terminalRequest->update([
            'status' => $data['status'], 'handled_by' => $request->user()->id, 'handled_at' => now(), 'response_note' => $data['note'] ?? $terminalRequest->response_note,
        ]);

        return back()->with('status', "{$terminalRequest->reference} is now {$data['status']}.");
    }
}
