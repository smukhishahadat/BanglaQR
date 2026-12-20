<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\QrCode;
use App\Models\User;
use App\Services\BanglaQrGenerator;
use App\Services\QrIssuer;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** QR codes across all merchants. Everyone in the back office can look; admin and staff can issue; admin and risk can disable. */
class QrCodeController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');
        $term = trim((string) $request->query('q'));

        $qrs = QrCode::with(['merchant:id,business_name,merchant_code', 'apiClient:id,name'])
            ->when($term !== '', fn ($q) => $q->where(function ($w) use ($term) {
                $w->where('label', 'like', "%{$term}%")->orWhere('reference', 'like', "%{$term}%")
                    ->orWhere('external_ref', 'like', "%{$term}%")->orWhere('public_id', 'like', "%{$term}%")
                    ->orWhereHas('merchant', fn ($m) => $m->search($term));
                if (preg_match('/^BQR-?0*(\d+)$/i', $term, $m)) {
                    $w->orWhere('id', (int) $m[1]);
                }
            }))
            ->when($request->query('type'), fn ($q, $v) => $q->where('type', $v))
            ->when($request->query('source') === 'api', fn ($q) => $q->whereNotNull('api_client_id'))
            ->when($request->query('source') === 'portal', fn ($q) => $q->whereNull('api_client_id'))
            ->when($status === 'expired', fn ($q) => $q->where('status', QrCode::ACTIVE)->where('expires_at', '<', now()))
            ->when($status === 'active', fn ($q) => $q->where('status', QrCode::ACTIVE)->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>=', now())))
            ->when(in_array($status, ['used', 'disabled'], true), fn ($q) => $q->where('status', $status))
            ->latest('id')->paginate(20)->withQueryString();

        return view('backoffice.qr.index', [
            'qrs' => $qrs,
            'counts' => QrCode::selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
        ]);
    }

    public function show(Request $request, QrCode $qrCode, BanglaQrGenerator $generator): View
    {
        $qrCode->load(['merchant', 'apiClient']);

        return view('backoffice.qr.show', [
            'qr' => $qrCode,
            'svg' => $generator->svg($qrCode->payload, 300),
            'fields' => $generator->parse($qrCode->payload),
            'payments' => $qrCode->transactions()->where('status', 'success')->count(),
            'print' => $request->boolean('print'),
            'canDisable' => in_array($request->user()->role, [User::ADMIN, User::RISK], true),
        ]);
    }

    public function download(QrCode $qrCode, BanglaQrGenerator $generator): Response
    {
        return response($generator->svg($qrCode->payload, 600), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="'.$qrCode->displayId().'-'.Str::slug($qrCode->label).'.svg"',
        ]);
    }

    public function create(): View
    {
        return view('backoffice.qr.create', [
            'merchants' => Merchant::where('status', Merchant::APPROVED)->orderBy('business_name')->get(['id', 'business_name', 'merchant_code']),
        ]);
    }

    public function store(Request $request, QrIssuer $issuer): RedirectResponse
    {
        $data = $request->validate([
            'merchant_id' => ['required', Rule::exists('merchants', 'id')->where('status', Merchant::APPROVED)],
            'type' => ['required', Rule::in([QrCode::TYPE_STATIC, QrCode::TYPE_DYNAMIC])],
            'label' => ['required', 'string', 'max:80'],
            'amount' => ['required_if:type,dynamic', 'nullable', 'numeric', 'min:1', 'max:500000'],
            'expires_in' => ['nullable', 'integer', 'min:1', 'max:10080'],
        ]);

        $merchant = Merchant::findOrFail($data['merchant_id']);
        $qr = $issuer->issue(
            $merchant, $data['type'], $data['label'],
            isset($data['amount']) ? (float) $data['amount'] : null,
            isset($data['expires_in']) ? (int) $data['expires_in'] : null,
            null, null, null, null, $request->user()->id,
        );

        Audit::log('qr.issued', "{$request->user()->name} issued {$qr->type} QR {$qr->displayId()} for {$merchant->business_name}", $qr);

        return redirect()->route($request->user()->role.'.qr.show', $qr)->with('status', 'QR code generated.');
    }

    public function disable(Request $request, QrCode $qrCode): RedirectResponse
    {
        abort_unless(in_array($request->user()->role, [User::ADMIN, User::RISK], true), 403);

        if ($qrCode->status !== QrCode::ACTIVE) {
            return back()->withErrors(['qr' => 'Only active QR codes can be disabled.']);
        }

        $qrCode->update(['status' => QrCode::DISABLED]);

        return back()->with('status', 'QR code disabled. Payments on it will no longer be accepted.');
    }
}
