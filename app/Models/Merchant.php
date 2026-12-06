<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Merchant extends Model
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    public const SUSPENDED = 'suspended';

    protected $fillable = [
        'user_id', 'merchant_code', 'business_name', 'business_type', 'mcc', 'trade_license_no',
        'nid_no', 'phone', 'address', 'city', 'status', 'mdr_percent',
        'bank_name', 'bank_branch', 'bank_account_name', 'bank_account_no',
        'reviewed_by', 'reviewed_at', 'review_note',
    ];

    protected function casts(): array
    {
        return ['mdr_percent' => 'decimal:2', 'reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Merchant $m) {
            if (! $m->merchant_code) {
                do {
                    $code = 'BQ'.random_int(10000000, 99999999);
                } while (static::where('merchant_code', $code)->exists());
                $m->merchant_code = $code;
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function qrCodes(): HasMany
    {
        return $this->hasMany(QrCode::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(Settlement::class);
    }

    public function isApproved(): bool
    {
        return $this->status === self::APPROVED;
    }

    public function scopeSearch(Builder $q, ?string $term): Builder
    {
        return $term
            ? $q->where(fn ($w) => $w->where('business_name', 'like', "%{$term}%")
                ->orWhere('merchant_code', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%")
                ->orWhere('trade_license_no', 'like', "%{$term}%"))
            : $q;
    }
}
