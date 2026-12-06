<?php

namespace App\Http\Controllers\Customer;

use App\Models\QrCode;
use App\Services\BanglaQrGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QrCodeController extends CustomerController
{
    public function index(Request $request): View
    {
        $merchant = $this->merchant($request);

        return view('customer.qr.index', [
            'merchant' => $merchant,
            'qrCodes' => $merchant->qrCodes()->latest()->paginate(12),
        ]);
    }

    public function create(Request $request): View
    {
        return view('customer.qr.create', ['merchant' => $this->merchant($request)]);
    }

    public function store(Request $request, BanglaQrGenerator $generator): RedirectResponse
    {
        $merchant = $this->merchant($request);

        if (! $merchant->isApproved()) {
            return redirect()->route('customer.qr.index')
                ->withErrors(['qr' => 'QR codes can be issued once your merchant account is approved.']);
        }

        $data = $request->validate([
            'type' => ['required', Rule::in([QrCode::TYPE_STATIC, QrCode::TYPE_DYNAMIC])],
            'label' => ['required', 'string', 'max:80'],
            'amount' => ['required_if:type,dynamic', 'nullable', 'numeric', 'min:1', 'max:500000'],
            'expires_in' => ['nullable', 'integer', 'min:1', 'max:10080'],
        ]);

        $dynamic = $data['type'] === QrCode::TYPE_DYNAMIC;
        $reference = $dynamic ? 'INV'.strtoupper(Str::random(10)) : null;
        $amount = $dynamic ? round((float) $data['amount'], 2) : null;

        $qr = $merchant->qrCodes()->create([
            'type' => $data['type'],
            'label' => $data['label'],
            'reference' => $reference,
            'amount' => $amount,
            'payload' => $generator->build($merchant, $amount, $reference),
            'status' => QrCode::ACTIVE,
            'expires_at' => $dynamic && ! empty($data['expires_in']) ? now()->addMinutes((int) $data['expires_in']) : null,
        ]);

        return redirect()->route('customer.qr.show', $qr)->with('status', 'QR code created.');
    }

    public function show(Request $request, QrCode $qrCode, BanglaQrGenerator $generator): View
    {
        $merchant = $this->owned($request, $qrCode);

        return view('customer.qr.show', [
            'merchant' => $merchant,
            'qr' => $qrCode,
            'svg' => $generator->svg($qrCode->payload, 300),
            'fields' => $generator->parse($qrCode->payload),
        ]);
    }

    public function download(Request $request, QrCode $qrCode, BanglaQrGenerator $generator): Response
    {
        $this->owned($request, $qrCode);

        return response($generator->svg($qrCode->payload, 600), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="bangla-qr-'.Str::slug($qrCode->label).'.svg"',
        ]);
    }

    public function disable(Request $request, QrCode $qrCode): RedirectResponse
    {
        $this->owned($request, $qrCode);

        $qrCode->update(['status' => QrCode::DISABLED]);

        return back()->with('status', 'QR code disabled. It will no longer be accepted.');
    }

    private function owned(Request $request, QrCode $qr)
    {
        $merchant = $this->merchant($request);
        abort_unless($qr->merchant_id === $merchant->id, 404);

        return $merchant;
    }
}
