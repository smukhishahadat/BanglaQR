<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public const ADMIN = 'admin';
    public const STAFF = 'staff';
    public const MANAGER = 'manager';
    public const OFFICER = 'officer';      // field Acquiring Officer: applications, KYC, QR issuance, visits
    public const RISK = 'risk';            // risk and operations: exceptions, suspensions, settlement batches
    public const ACCOUNTS = 'accounts';
    public const MERCHANT = 'merchant';    // owner of a merchant: the merchant portal
    public const CUSTOMER = 'customer';    // someone who pays: the customer portal

    protected $fillable = ['name', 'email', 'phone', 'password', 'role', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function merchant(): HasOne
    {
        return $this->hasOne(Merchant::class);
    }

    public function assignedMerchants(): HasMany
    {
        return $this->hasMany(Merchant::class, 'assigned_to');
    }

    public function officerProfile(): HasOne
    {
        return $this->hasOne(OfficerProfile::class);
    }

    public function profile(): HasOne
    {
        return $this->hasOne(CustomerProfile::class);
    }

    public function paymentAccounts(): HasMany
    {
        return $this->hasMany(PaymentAccount::class);
    }

    public function savedMerchants(): BelongsToMany
    {
        return $this->belongsToMany(Merchant::class, 'saved_merchants')->withTimestamps();
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(Dispute::class);
    }

    /** 01711482482 -> 01XXX-XXX482 */
    public function maskedPhone(): ?string
    {
        $p = preg_replace('/\D/', '', (string) $this->phone);

        return strlen($p) >= 8 ? substr($p, 0, 2).'XXX-XXX'.substr($p, -3) : null;
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ADMIN;
    }

    /** Roles an administrator can create from the Team screen. */
    public const TEAM_ROLES = [self::STAFF, self::MANAGER, self::OFFICER, self::RISK, self::ACCOUNTS];

    /** Route name of this user's panel landing page (admin.dashboard, customer.dashboard, merchant.dashboard ...). */
    public function homeRoute(): string
    {
        return $this->role.'.dashboard';
    }
}
