<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Refund extends Model
{
    public const REQUESTED = 'requested';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    public const REFUNDED = 'refunded';   // payer has been paid back

    protected $fillable = [
        'reference', 'transaction_id', 'merchant_id', 'amount', 'mdr_returned', 'merchant_debit', 'reason', 'status',
        'requested_by', 'requested_via', 'decided_by', 'decided_at', 'decision_note',
        'psp_refund_ref', 'refunded_at', 'refunded_by', 'settlement_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2', 'mdr_returned' => 'decimal:2', 'merchant_debit' => 'decimal:2',
            'decided_at' => 'datetime', 'refunded_at' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function refunder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(Settlement::class);
    }
}
