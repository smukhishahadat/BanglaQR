<?php

namespace App\Http\Controllers\Officer;

use App\Models\Merchant;
use App\Models\QrCode;
use App\Services\BanglaQrGenerator;
use App\Services\QrIssuer;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** QR Issuance: issue a first QR for approved merchants the officer onboarded, and track the stand being handed over. */
class QrIssuanceController extends OfficerController
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('officer.qr.index', [
            'ready' => $this->desk()->merchants($user)->where('status', Merchant::APPROVED)->get()->filter(fn ($m) => ! $m->has_qr)->values(),
            'issued' => QrCode::with(['merchant:id,business_name,onboarded_by', 'issuer:id,name'])
                ->whereHas('merchant', fn ($m) => $m->where('onboarded_by', $user->id))->latest('id')->take(40)->get(),
        ]);
    }

    public function issue(Request $request, Merchant $merchant, QrIssuer $issuer): RedirectResponse
    {
        $this->own($request, $merchant);

        if (! $merchant->isApproved()) {
            return back()->withErrors(['qr' => 'A QR can be issued once the merchant is approved.']);
        }

        $qr = $issuer->issue($merchant, QrCode::TYPE_STATIC, 'Main counter', null, null, null, null, null, null, $request->user()->id);
        Audit::log('qr.issued', "{$request->user()->name} issued {$qr->displayId()} for {$merchant->business_name}", $qr);

        return redirect()->route('officer.qr.show', $qr)->with('status', 'QR issued. Print it, then deliver the stand and mark it delivered.');
    }

    public function show(Request $request, QrCode $qrCode, BanglaQrGenerator $generator): View
    {
        $this->owned($request, $qrCode);

        return view('officer.qr.show', [
            'qr' => $qrCode->load('merchant', 'issuer'),
            'svg' => $generator->svg($qrCode->payload, 300),
            'print' => $request->boolean('print'),
        ]);
    }

    public function download(Request $request, QrCode $qrCode, BanglaQrGenerator $generator): Response
    {
        $this->owned($request, $qrCode);

        return response($generator->svg($qrCode->payload, 600), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="'.$qrCode->displayId().'-'.Str::slug($qrCode->label).'.svg"',
        ]);
    }

    public function deliver(Request $request, QrCode $qrCode): RedirectResponse
    {
        $this->owned($request, $qrCode);
        $qrCode->update(['delivered_at' => $qrCode->delivered_at ?? now()]);

        return back()->with('status', 'Marked as delivered.');
    }

    private function owned(Request $request, QrCode $qr): void
    {
        abort_unless((int) $qr->merchant()->value('onboarded_by') === $request->user()->id, 404);
    }
}
