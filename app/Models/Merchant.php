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
    public const INFO_REQUESTED = 'info_requested';

    /** Statuses that mean the application is still being worked on. */
    public const OPEN = [self::PENDING, self::INFO_REQUESTED];

    protected $fillable = [
        'user_id', 'merchant_code', 'business_name', 'business_type', 'mcc', 'trade_license_no',
        'nid_no', 'phone', 'address', 'city', 'status', 'mdr_percent',
        'bank_name', 'bank_branch', 'bank_account_name', 'bank_account_no',
        'reviewed_by', 'reviewed_at', 'review_note', 'assigned_to', 'assigned_at', 'kyc_checks',
    ];

    protected function casts(): array
    {
        return [
            'mdr_percent' => 'decimal:2',
            'reviewed_at' => 'datetime',
            'assigned_at' => 'datetime',
            'kyc_checks' => 'array',
        ];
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

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function events(): HasMany
    {
        return $this->hasMany(OnboardingEvent::class)->latest('id');
    }

    public function logEvent(string $type, ?string $note = null, ?User $by = null): OnboardingEvent
    {
        return $this->events()->create(['user_id' => $by?->id, 'type' => $type, 'note' => $note]);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->created_at->lte(now()->subHours(config('bangla_qr.onboarding.sla_hours')));
    }

    public function kycTotal(): int
    {
        return count(config('bangla_qr.onboarding.kyc'));
    }

    public function kycPassed(): int
    {
        $checks = $this->kyc_checks ?? [];

        return collect(array_keys(config('bangla_qr.onboarding.kyc')))->filter(fn ($k) => ! empty($checks[$k]))->count();
    }

    public function kycComplete(): bool
    {
        return $this->kycPassed() === $this->kycTotal();
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereIn('status', self::OPEN);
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
