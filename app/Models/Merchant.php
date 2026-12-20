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
        'docs_received', 'field_verified_at', 'field_verified_by', 'field_note',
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
            'docs_received' => 'array',
            'field_verified_at' => 'datetime',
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
        $missing = collect(self::SUBMISSION_FIELDS)->filter(fn ($label, $field) => blank($this->{$field}))->values()->all();

        if ($this->hasPlaceholderEmail()) {
            $missing[] = 'owner email';
        }

        return $missing;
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

    public const STAGES = [
        'submitted' => 'Submitted', 'doc_check' => 'Doc check', 'field_visit' => 'Field visit', 'ready' => 'Ready to submit',
        'with_manager' => 'With manager', 'approved' => 'Approved', 'qr_issued' => 'QR issued', 'rejected' => 'Rejected',
    ];

    /** Placeholder login used by a quick application that only has a phone number. */
    public const PLACEHOLDER_EMAIL = '@pending.invalid';

    public function visits(): HasMany
    {
        return $this->hasMany(FieldVisit::class);
    }

    public function applicationNo(): string
    {
        return 'APP-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function hasPlaceholderEmail(): bool
    {
        return str_ends_with((string) $this->user?->email, self::PLACEHOLDER_EMAIL);
    }

    /** @return array{0:int,1:int} documents collected, documents needed */
    public function docsProgress(): array
    {
        $need = array_keys(config('bangla_qr.onboarding.documents'));

        return [count(array_filter($need, fn ($k) => ! empty($this->docs_received[$k]))), count($need)];
    }

    /** Label of the first document still to collect, or null when all are in. */
    public function firstMissingDocument(): ?string
    {
        foreach (config('bangla_qr.onboarding.documents') as $key => $label) {
            if (empty($this->docs_received[$key])) {
                return $label;
            }
        }

        return null;
    }

    /**
     * Where the application sits in an Acquiring Officer's pipeline.
     * "Submitted" means the officer has lodged it and nothing has been collected yet.
     * Load `withExists('qrCodes as has_qr')` when listing, to avoid a query per row.
     */
    public function stage(): string
    {
        if ($this->status === self::REJECTED) {
            return 'rejected';
        }
        if (in_array($this->status, [self::APPROVED, self::SUSPENDED], true)) {
            return ($this->getAttribute('has_qr') ?? $this->qrCodes()->exists()) ? 'qr_issued' : 'approved';
        }

        [$have, $need] = $this->docsProgress();

        return match (true) {
            $have === 0 => 'submitted',
            $have < $need => 'doc_check',
            ! $this->field_verified_at => 'field_visit',
            in_array($this->status, [self::DRAFT, self::RETURNED], true) => 'ready',
            default => 'with_manager',
        };
    }

    public function stageLabel(): string
    {
        return self::STAGES[$this->stage()];
    }

    public function kycLabel(): string
    {
        [$have, $need] = $this->docsProgress();

        return match (true) {
            $this->status === self::REJECTED => 'Mismatch',
            $have >= $need && $need > 0 => 'Verified',
            $have > 0 => 'Incomplete',
            default => 'Pending',
        };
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
