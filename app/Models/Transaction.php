<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    public const SUCCESS = 'success';
    public const FAILED = 'failed';

    protected $fillable = [
        'psp_ref', 'merchant_id', 'qr_code_id', 'customer_id', 'payment_account_id', 'outlet_id', 'cashier_id', 'settlement_id', 'amount', 'mdr_amount', 'net_amount',
        'currency', 'channel', 'payer_name', 'payer_account', 'status', 'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'mdr_amount' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function qrCode(): BelongsTo
    {
        return $this->belongsTo(QrCode::class);
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(Cashier::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(PaymentAccount::class);
    }

    public function disputes(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Dispute::class);
    }

    public function refunds(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(Settlement::class);
    }

    public function scopeSuccessful(Builder $q): Builder
    {
        return $q->where('status', self::SUCCESS);
    }

    /** Shared filter set used by the back office and customer panels. */
    public function scopeFilter(Builder $q, array $f): Builder
    {
        return $q
            ->when($f['status'] ?? null, fn ($w, $v) => $w->where('status', $v))
            ->when($f['channel'] ?? null, fn ($w, $v) => $w->where('channel', $v))
            ->when($f['min'] ?? null, fn ($w, $v) => $w->where('amount', '>=', $v))
            ->when($f['from'] ?? null, fn ($w, $v) => $w->where('paid_at', '>=', $v.' 00:00:00'))
            ->when($f['to'] ?? null, fn ($w, $v) => $w->where('paid_at', '<=', $v.' 23:59:59'))
            ->when($f['q'] ?? null, fn ($w, $v) => $w->where(fn ($x) => $x
                ->where('psp_ref', 'like', "%{$v}%")
                ->orWhere('payer_account', 'like', "%{$v}%")
                ->orWhereHas('merchant', fn ($m) => $m->search($v))));
    }
}
