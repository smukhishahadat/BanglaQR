<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class QrCode extends Model
{
    public const TYPE_STATIC = 'static';
    public const TYPE_DYNAMIC = 'dynamic';

    public const ACTIVE = 'active';
    public const USED = 'used';
    public const DISABLED = 'disabled';

    protected $fillable = ['public_id', 'merchant_id', 'api_client_id', 'outlet_id', 'cashier_id', 'issued_by', 'delivered_at', 'external_ref', 'type', 'label', 'reference', 'amount', 'payload', 'status', 'expires_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'expires_at' => 'datetime', 'delivered_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (QrCode $qr) {
            $qr->public_id ??= (string) Str::ulid();
        });
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(Cashier::class);
    }

    public function apiClient(): BelongsTo
    {
        return $this->belongsTo(ApiClient::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    /** Shown in the UI and quoted by staff: BQR-0012841. */
    public function displayId(): string
    {
        return 'BQR-'.str_pad((string) $this->id, 7, '0', STR_PAD_LEFT);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function displayStatus(): string
    {
        return $this->status === self::ACTIVE && $this->isExpired() ? 'expired' : $this->status;
    }
}
