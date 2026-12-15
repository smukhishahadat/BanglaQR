<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Dispute extends Model
{
    public const OPEN = 'open';
    public const UNDER_REVIEW = 'under_review';
    public const RESOLVED = 'resolved';
    public const REJECTED = 'rejected';

    /** Disputes that still need work. */
    public const ACTIVE = [self::OPEN, self::UNDER_REVIEW];

    protected $fillable = [
        'reference', 'transaction_id', 'user_id', 'merchant_id', 'reason', 'details', 'status',
        'handled_by', 'handled_at', 'resolution_note', 'refund_id',
    ];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function refund(): BelongsTo
    {
        return $this->belongsTo(Refund::class);
    }

    public function reasonLabel(): string
    {
        return config('bangla_qr.dispute_reasons')[$this->reason] ?? $this->reason;
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }
}
