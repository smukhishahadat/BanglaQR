<?php

namespace App\Http\Controllers\MerchantPortal;

use App\Models\Cashier;
use App\Models\QrCode;
use App\Services\BanglaQrGenerator;
use App\Services\QrIssuer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QrCodeController extends MerchantPortalController
{
    public function index(Request $request): View
    {
        $merchant = $this->merchant($request);

        return view('merchant.qr.index', [
            'merchant' => $merchant,
            'qrCodes' => $this->scoped($merchant->qrCodes()->with(['apiClient:id,name', 'outlet:id,name', 'cashier:id,counter']), $request)->latest()->paginate(12),
        ]);
    }

    public function create(Request $request): View
    {
        $merchant = $this->merchant($request);

        return view('merchant.qr.create', [
            'merchant' => $merchant,
            'outlets' => $merchant->outlets()->where('status', 'active')->with(['cashiers' => fn ($q) => $q->where('is_active', true)])->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, QrIssuer $issuer): RedirectResponse
    {
        $merchant = $this->merchant($request);

        if (! $merchant->isApproved()) {
            return redirect()->route('merchant.qr.index')
                ->withErrors(['qr' => 'QR codes can be issued once your merchant account is approved.']);
        }

        $data = $request->validate([
            'type' => ['required', Rule::in([QrCode::TYPE_STATIC, QrCode::TYPE_DYNAMIC])],
            'label' => ['required', 'string', 'max:80'],
            'amount' => ['required_if:type,dynamic', 'nullable', 'numeric', 'min:1', 'max:500000'],
            'expires_in' => ['nullable', 'integer', 'min:1', 'max:10080'],
            'outlet_id' => ['nullable', Rule::exists('outlets', 'id')->where('merchant_id', $merchant->id)->where('status', 'active')],
            'cashier_id' => ['nullable', Rule::exists('cashiers', 'id')->where('merchant_id', $merchant->id)->where('is_active', true)->where(fn ($q) => $request->filled('outlet_id') ? $q->where('outlet_id', $request->input('outlet_id')) : $q)],
        ], ['cashier_id.exists' => 'Choose a cashier who works at the selected outlet.']);

        if (! empty($data['cashier_id']) && empty($data['outlet_id'])) {
            $data['outlet_id'] = Cashier::find($data['cashier_id'])->outlet_id;   // a counter implies its outlet
        }

        $qr = $issuer->issue(
            $merchant, $data['type'], $data['label'],
            isset($data['amount']) ? (float) $data['amount'] : null,
            isset($data['expires_in']) ? (int) $data['expires_in'] : null,
            null, null,
            isset($data['outlet_id']) ? (int) $data['outlet_id'] : null,
            isset($data['cashier_id']) ? (int) $data['cashier_id'] : null,
        );

        return redirect()->route('merchant.qr.show', $qr)->with('status', 'QR code created.');
    }

    public function show(Request $request, QrCode $qrCode, BanglaQrGenerator $generator): View
    {
        $merchant = $this->owned($request, $qrCode);

        return view('merchant.qr.show', [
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
