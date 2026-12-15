<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A wallet or bank account a customer pays from. Only the last four digits are kept. */
class PaymentAccount extends Model
{
    public const WALLET = 'wallet';
    public const BANK = 'bank';
    public const PENDING = 'pending';
    public const ACTIVE = 'active';

    protected $fillable = [
        'user_id', 'type', 'provider', 'channel', 'label', 'holder_name', 'last4', 'is_default', 'status',
        'verification_hash', 'verification_expires_at', 'verified_at',
    ];

    protected $hidden = ['verification_hash'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'verification_expires_at' => 'datetime', 'verified_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    public function masked(): string
    {
        return '••• '.$this->last4;
    }
}
