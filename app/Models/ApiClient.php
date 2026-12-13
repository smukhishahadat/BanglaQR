<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

/** A third party (marketplace, ERP, PSP, POS vendor) that creates Bangla QR codes for linked merchants through the API. */
class ApiClient extends Model
{
    public const SCOPES = [
        'qr:create' => 'Create QR codes',
        'qr:read' => 'Read and list its QR codes',
        'qr:disable' => 'Disable its QR codes',
        'transactions:read' => 'Read payments made on its QR codes',
        'merchants:read' => 'List the merchants it is linked to',
    ];

    protected $fillable = [
        'name', 'contact_email', 'key_prefix', 'key_hash', 'scopes', 'allowed_ips', 'rate_limit',
        'webhook_url', 'webhook_secret', 'is_active', 'last_used_at', 'created_by',
    ];

    protected $hidden = ['key_hash', 'webhook_secret'];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'allowed_ips' => 'array',
            'is_active' => 'boolean',
            'last_used_at' => 'datetime',
            'webhook_secret' => 'encrypted',
        ];
    }

    /** @return array{0:string,1:string,2:string} [plain key, display prefix, sha256 hash] */
    public static function issueKey(): array
    {
        $plain = 'bqr_live_'.Str::random(40);

        return [$plain, substr($plain, 0, 14), hash('sha256', $plain)];
    }

    public static function findByKey(string $plain): ?self
    {
        return static::where('key_hash', hash('sha256', $plain))->first();
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }

    /** Empty allow-list means any address. Entries may be single IPs or CIDR ranges. */
    public function ipAllowed(string $ip): bool
    {
        $list = $this->allowed_ips ?? [];

        return $list === [] || IpUtils::checkIp($ip, $list);
    }

    public function merchants(): BelongsToMany
    {
        return $this->belongsToMany(Merchant::class, 'api_client_merchant')->withTimestamps();
    }

    public function qrCodes(): HasMany
    {
        return $this->hasMany(QrCode::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
