<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Employee details for an Acquiring Officer: branch, monthly target and commission rates (set by an administrator). */
class OfficerProfile extends Model
{
    protected $fillable = ['user_id', 'employee_id', 'branch', 'city', 'monthly_target', 'commission_per_approval', 'commission_per_qr'];

    protected function casts(): array
    {
        return ['commission_per_approval' => 'decimal:2', 'commission_per_qr' => 'decimal:2'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Profiles are created on first use with neutral defaults, so a new officer account works straight away. */
    public static function for(User $user): self
    {
        return static::firstOrCreate(['user_id' => $user->id], ['employee_id' => 'OFF-'.str_pad((string) $user->id, 4, '0', STR_PAD_LEFT)]);
    }

    public function location(): string
    {
        return $this->branch.' · '.$this->city;
    }
}
