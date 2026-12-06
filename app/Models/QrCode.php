<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QrCode extends Model
{
    public const TYPE_STATIC = 'static';
    public const TYPE_DYNAMIC = 'dynamic';

    public const ACTIVE = 'active';
    public const USED = 'used';
    public const DISABLED = 'disabled';

    protected $fillable = ['merchant_id', 'type', 'label', 'reference', 'amount', 'payload', 'status', 'expires_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'expires_at' => 'datetime'];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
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
