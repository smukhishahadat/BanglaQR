<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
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
    public const OFFICER = 'officer';
    public const ACCOUNTS = 'accounts';
    public const CUSTOMER = 'customer';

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

    public function isAdmin(): bool
    {
        return $this->role === self::ADMIN;
    }

    /** Roles an administrator can create from the Team screen. */
    public const TEAM_ROLES = [self::STAFF, self::MANAGER, self::OFFICER, self::ACCOUNTS];

    /** Route name of this user's panel landing page (admin.dashboard, staff.dashboard, customer.dashboard). */
    public function homeRoute(): string
    {
        return $this->role.'.dashboard';
    }
}
