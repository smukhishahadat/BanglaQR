<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public const AREAS = ['auth' => 'Sign-ins', 'merchant' => 'Merchants', 'settlement' => 'Settlements', 'refund' => 'Refunds', 'api_client' => 'API clients', 'user' => 'Users', 'qr' => 'QR codes'];

    public function index(Request $request): View
    {
        $area = $request->query('area');
        $term = trim((string) $request->query('q'));

        return view('admin.audit.index', [
            'logs' => AuditLog::with('user:id,name,role')
                ->when(array_key_exists((string) $area, self::AREAS), fn ($q) => $q->where('action', 'like', $area.'.%'))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('summary', 'like', "%{$term}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%"))))
                ->when($request->query('from'), fn ($q, $v) => $q->where('created_at', '>=', $v.' 00:00:00'))
                ->when($request->query('to'), fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'))
                ->latest('id')->paginate(30)->withQueryString(),
            'areas' => self::AREAS,
            'area' => $area,
        ]);
    }
}
