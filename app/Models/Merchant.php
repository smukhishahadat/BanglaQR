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
    public const DRAFT = 'draft';          // maker is still preparing it; invisible to the manager
    public const RETURNED = 'returned';    // manager sent it back to the maker

    /** Statuses that mean the application is still being worked on. */
    public const OPEN = [self::PENDING, self::INFO_REQUESTED, self::RETURNED];

    /** Fields a maker must fill in before an application can be submitted to the manager. */
    public const SUBMISSION_FIELDS = [
        'business_name' => 'business name', 'mcc' => 'category', 'phone' => 'phone', 'address' => 'address', 'city' => 'city',
        'trade_license_no' => 'trade licence no.', 'nid_no' => 'owner NID', 'bank_name' => 'bank',
        'bank_account_name' => 'account name', 'bank_account_no' => 'account number',
    ];

    protected $fillable = [
        'user_id', 'merchant_code', 'business_name', 'business_type', 'mcc', 'trade_license_no',
        'nid_no', 'phone', 'address', 'city', 'status', 'mdr_percent',
        'bank_name', 'bank_branch', 'bank_account_name', 'bank_account_no',
        'reviewed_by', 'reviewed_at', 'review_note', 'assigned_to', 'assigned_at', 'kyc_checks',
        'onboarded_by', 'channel', 'proposed_mdr', 'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'mdr_percent' => 'decimal:2',
            'reviewed_at' => 'datetime',
            'assigned_at' => 'datetime',
            'kyc_checks' => 'array',
            'proposed_mdr' => 'decimal:2',
            'submitted_at' => 'datetime',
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

    public function onboarder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'onboarded_by');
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

    /** Created through the back-office dashboard by a maker, so a manager must decide it. */
    public function isDashboardOnboarded(): bool
    {
        return $this->onboarded_by !== null;
    }

    public function isMakerEditable(): bool
    {
        return in_array($this->status, [self::DRAFT, self::RETURNED], true);
    }

    /** When the manager's SLA clock started. */
    public function clockStart()
    {
        return $this->submitted_at ?? $this->created_at;
    }

    /** Past SLA only while the ball is with the manager or merchant, not while it is back with the maker. */
    public function isOverdue(): bool
    {
        return in_array($this->status, [self::PENDING, self::INFO_REQUESTED], true)
            && $this->clockStart()->lte(now()->subHours(config('bangla_qr.onboarding.sla_hours')));
    }

    /** @return list<string> labels of required fields that are still empty */
    public function missingForSubmission(): array
    {
        return collect(self::SUBMISSION_FIELDS)->filter(fn ($label, $field) => blank($this->{$field}))->values()->all();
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

    public function outlets(): HasMany
    {
        return $this->hasMany(Outlet::class);
    }

    public function cashiers(): HasMany
    {
        return $this->hasMany(Cashier::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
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
