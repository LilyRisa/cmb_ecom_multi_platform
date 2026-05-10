<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * TikTok Shop Model
 * 
 * @property int $id
 * @property int $tenant_id
 * @property int|null $store_id
 * @property string $shop_id
 * @property string|null $shop_name
 * @property string|null $seller_id
 * @property string|null $seller_name
 * @property string $access_token
 * @property string|null $refresh_token
 * @property Carbon|null $access_token_expired_at
 * @property Carbon|null $refresh_token_expired_at
 * @property string $status
 * @property string|null $shop_cipher
 * @property array|null $permissions
 * @property array|null $metadata
 * @property Carbon|null $last_sync_at
 * @property Carbon|null $last_order_sync_at
 * @property Carbon|null $last_product_sync_at
 * @property bool $webhook_enabled
 * @property string|null $webhook_subscription_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class TikTokShop extends Model
{
    use HasFactory;

    protected $table = 'tiktok_shops';

    protected $fillable = [
        'tenant_id',
        'store_id',
        'shop_id',
        'shop_name',
        'seller_id',
        'seller_name',
        'access_token',
        'refresh_token',
        'access_token_expired_at',
        'refresh_token_expired_at',
        'status',
        'shop_cipher',
        'permissions',
        'metadata',
        'last_sync_at',
        'last_order_sync_at',
        'last_product_sync_at',
        'webhook_enabled',
        'webhook_subscription_id',
    ];

    protected $casts = [
        'access_token' => 'encrypted',
        'refresh_token' => 'encrypted',
        'access_token_expired_at' => 'datetime',
        'refresh_token_expired_at' => 'datetime',
        'permissions' => 'array',
        'metadata' => 'array',
        'webhook_enabled' => 'boolean',
        'last_sync_at' => 'datetime',
        'last_order_sync_at' => 'datetime',
        'last_product_sync_at' => 'datetime',
    ];

    // Status constants
    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_REVOKED = 'revoked';

    // Relationships
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    // Status checks
    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE && !$this->isTokenExpired();
    }

    public function isTokenExpired(): bool
    {
        return $this->access_token_expired_at 
            && $this->access_token_expired_at->isPast();
    }

    public function needsRefresh(): bool
    {
        if (!$this->refresh_token) {
            return false;
        }

        if (!$this->access_token_expired_at) {
            return false;
        }

        // Refresh if token expires in less than 10 minutes
        return $this->access_token_expired_at->diffInMinutes(now()) < 10;
    }

    public function canRefreshToken(): bool
    {
        return !empty($this->refresh_token) 
            && $this->refresh_token_expired_at 
            && $this->refresh_token_expired_at->isFuture();
    }

    // Mutators
    public function setAccessTokenAttribute(string $value): void
    {
        // Token is encrypted by the cast, we just need to hash it for comparison
        $this->attributes['access_token'] = $value;
    }

    // Helpers
    public function markAsExpired(): void
    {
        $this->update(['status' => self::STATUS_EXPIRED]);
    }

    public function markAsRevoked(): void
    {
        $this->update(['status' => self::STATUS_REVOKED]);
    }

    public function updateTokens(array $tokens): void
    {
        $update = [
            'access_token' => $tokens['access_token'],
        ];

        if (isset($tokens['refresh_token'])) {
            $update['refresh_token'] = $tokens['refresh_token'];
        }

        if (isset($tokens['expires_in'])) {
            $update['access_token_expired_at'] = now()->addSeconds($tokens['expires_in']);
        }

        if (isset($tokens['refresh_token_expires_in'])) {
            $update['refresh_token_expired_at'] = now()->addSeconds($tokens['refresh_token_expires_in']);
        }

        $this->update($update);
    }

    public function updateLastSync(string $type = 'general'): void
    {
        $update = ['last_sync_at' => now()];

        switch ($type) {
            case 'order':
                $update['last_order_sync_at'] = now();
                break;
            case 'product':
                $update['last_product_sync_at'] = now();
                break;
        }

        $this->update($update);
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeExpiredTokens($query)
    {
        return $query->where('status', self::STATUS_ACTIVE)
            ->where('access_token_expired_at', '<', now());
    }

    public function scopeNeedsRefresh($query)
    {
        return $query->active()
            ->whereNotNull('refresh_token')
            ->where('access_token_expired_at', '<', now()->addMinutes(10));
    }
}
