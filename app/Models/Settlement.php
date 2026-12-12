<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Settlement extends Model
{
    public const PENDING = 'pending';     // generated, awaiting accounts approval
    public const APPROVED = 'approved';   // approved, awaiting payout
    public const HELD = 'held';
    public const PAID = 'paid';

    protected $fillable = [
        'reference', 'merchant_id', 'period_start', 'period_end', 'txn_count',
        'gross_amount', 'mdr_amount', 'net_amount', 'status', 'bank_reference', 'paid_at', 'processed_by',
        'refund_amount', 'generated_by', 'approved_by', 'approved_at', 'hold_reason',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'datetime',
            'period_end' => 'datetime',
            'paid_at' => 'datetime',
            'approved_at' => 'datetime',
            'refund_amount' => 'decimal:2',
            'gross_amount' => 'decimal:2',
            'mdr_amount' => 'decimal:2',
            'net_amount' => 'decimal:2',
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }
}
