<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerProfile extends Model
{
    protected $fillable = ['user_id', 'monthly_limit', 'per_payment_limit', 'pin_hash', 'pin_attempts', 'pin_locked_until', 'payments_paused'];

    protected $hidden = ['pin_hash'];

    protected function casts(): array
    {
        return [
            'monthly_limit' => 'decimal:2', 'per_payment_limit' => 'decimal:2',
            'pin_locked_until' => 'datetime', 'payments_paused' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasPin(): bool
    {
        return filled($this->pin_hash);
    }
}
