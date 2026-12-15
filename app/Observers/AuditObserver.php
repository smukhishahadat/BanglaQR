<?php

namespace App\Observers;

use App\Models\ApiClient;
use App\Models\Dispute;
use App\Models\Merchant;
use App\Models\QrCode;
use App\Models\Refund;
use App\Models\Settlement;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes the audit trail for sensitive state changes, wherever they happen (controllers, jobs, console).
 * Secrets are never written: a rotated API key is logged as "rotated", not as a hash.
 */
class AuditObserver
{
    public function created(Model $m): void
    {
        if ($m instanceof Settlement) {
            Audit::log('settlement.generated', "Settlement {$m->reference} generated, net ৳".number_format((float) $m->net_amount, 2), $m);
        } elseif ($m instanceof Refund) {
            Audit::log('refund.requested', "Refund {$m->reference} requested for ৳".number_format((float) $m->amount, 2)." ({$m->requested_via})", $m);
        } elseif ($m instanceof Dispute) {
            Audit::log('dispute.opened', "Dispute {$m->reference} opened: {$m->reasonLabel()}", $m);
        } elseif ($m instanceof ApiClient) {
            Audit::log('api_client.created', "API client {$m->name} created", $m);
        } elseif ($m instanceof User && in_array($m->role, User::TEAM_ROLES, true)) {
            Audit::log('user.created', "{$m->role} account {$m->email} created", $m);
        }
    }

    public function updated(Model $m): void
    {
        $changes = $m->getChanges();

        if ($m instanceof Merchant) {
            if (isset($changes['status'])) {
                $note = $m->review_note ? ': '.$m->review_note : '';
                Audit::log('merchant.'.$changes['status'], "{$m->business_name} ({$m->merchant_code}): {$m->getOriginal('status')} → {$changes['status']}{$note}", $m);
            }
            if (isset($changes['mdr_percent'])) {
                Audit::log('merchant.mdr_changed', "{$m->business_name} ({$m->merchant_code}): MDR {$m->getOriginal('mdr_percent')}% → {$changes['mdr_percent']}%", $m);
            }
        } elseif ($m instanceof Settlement && isset($changes['status'])) {
            $action = match ($changes['status']) {
                Settlement::PENDING => 'released',
                default => $changes['status'],   // approved | held | paid
            };
            $extra = match ($changes['status']) {
                Settlement::HELD => ': '.$m->hold_reason,
                Settlement::PAID => ' ('.$m->bank_reference.')',
                default => '',
            };
            Audit::log('settlement.'.$action, "Settlement {$m->reference} {$action}, net ৳".number_format((float) $m->net_amount, 2).$extra, $m);
        } elseif ($m instanceof Refund && isset($changes['status'])) {
            $extra = $changes['status'] === Refund::REJECTED && $m->decision_note ? ': '.$m->decision_note : '';
            Audit::log('refund.'.$changes['status'], "Refund {$m->reference} {$changes['status']}, ৳".number_format((float) $m->amount, 2).$extra, $m);
        } elseif ($m instanceof Dispute && isset($changes['status'])) {
            $extra = $m->resolution_note ? ': '.$m->resolution_note : '';
            Audit::log('dispute.'.$changes['status'], "Dispute {$m->reference} {$changes['status']}{$extra}", $m);
        } elseif ($m instanceof ApiClient) {
            if (isset($changes['key_hash'])) {
                Audit::log('api_client.key_rotated', "API key rotated for {$m->name}", $m);
            }
            if (isset($changes['is_active'])) {
                Audit::log($m->is_active ? 'api_client.reenabled' : 'api_client.revoked', "API client {$m->name} ".($m->is_active ? 're-enabled' : 'revoked'), $m);
            }
            $touched = array_values(array_intersect(array_keys($changes), ['scopes', 'allowed_ips', 'rate_limit', 'webhook_url', 'name']));
            if ($touched) {
                Audit::log('api_client.updated', "API client {$m->name} changed: ".implode(', ', $touched), $m);
            }
        } elseif ($m instanceof User) {
            if (isset($changes['role'])) {
                Audit::log('user.role_changed', "{$m->email}: role {$m->getOriginal('role')} → {$changes['role']}", $m);
            }
            if (isset($changes['is_active'])) {
                Audit::log($m->is_active ? 'user.activated' : 'user.deactivated', "{$m->email} ".($m->is_active ? 'activated' : 'deactivated'), $m);
            }
        } elseif ($m instanceof QrCode && ($changes['status'] ?? null) === QrCode::DISABLED) {
            Audit::log('qr.disabled', "QR {$m->displayId()} disabled", $m);
        }
    }
}
