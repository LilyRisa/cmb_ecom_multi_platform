<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductPlatformMapping extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'product_variant_id',
        'platform',
        'platform_product_id',
        'platform_variant_id',
        'platform_sku',
        'platform_product_name',
        'platform_image_url',
        'platform_price',
        'platform_stock',
        'status',
        'error_message',
        'last_synced_at',
        'match_type',
        'match_confidence',
        'platform_data',
        'settings',
    ];

    protected $casts = [
        'platform_price' => 'decimal:2',
        'platform_stock' => 'integer',
        'match_confidence' => 'decimal:2',
        'last_synced_at' => 'datetime',
        'platform_data' => 'array',
        'settings' => 'array',
    ];

    // Platform constants
    public const PLATFORM_TIKTOK = 'tiktok';
    public const PLATFORM_SHOPEE = 'shopee';
    public const PLATFORM_LAZADA = 'lazada';
    public const PLATFORM_AMAZON = 'amazon';
    public const PLATFORM_TIKI = 'tiki';

    public const PLATFORMS = [
        self::PLATFORM_TIKTOK,
        self::PLATFORM_SHOPEE,
        self::PLATFORM_LAZADA,
        self::PLATFORM_AMAZON,
        self::PLATFORM_TIKI,
    ];

    public const PLATFORM_LABELS = [
        self::PLATFORM_TIKTOK => 'TikTok Shop',
        self::PLATFORM_SHOPEE => 'Shopee',
        self::PLATFORM_LAZADA => 'Lazada',
        self::PLATFORM_AMAZON => 'Amazon',
        self::PLATFORM_TIKI => 'Tiki',
    ];

    // Match type constants
    public const MATCH_EXACT_SKU = 'exact_sku';
    public const MATCH_SIMILAR_NAME = 'similar_name';
    public const MATCH_MANUAL = 'manual';
    public const MATCH_BARCODE = 'barcode';

    // Status constants
    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_SYNCING = 'syncing';
    public const STATUS_ERROR = 'error';

    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function syncLogs(): HasMany
    {
        return $this->hasMany(ProductMappingSyncLog::class, 'mapping_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeForPlatform($query, string $platform)
    {
        return $query->where('platform', $platform);
    }

    public function scopeByVariant($query, int $variantId)
    {
        return $query->where('product_variant_id', $variantId);
    }

    public function getPlatformLabel(): string
    {
        return self::PLATFORM_LABELS[$this->platform] ?? $this->platform;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function markAsSyncing(): void
    {
        $this->update(['status' => self::STATUS_SYNCING]);
    }

    public function markAsActive(): void
    {
        $this->update([
            'status' => self::STATUS_ACTIVE,
            'error_message' => null,
            'last_synced_at' => now(),
        ]);
    }

    public function markAsError(string $message): void
    {
        $this->update([
            'status' => self::STATUS_ERROR,
            'error_message' => $message,
        ]);
    }

    public function getSetting(string $key, $default = null)
    {
        $settings = $this->settings ?? [];
        return $settings[$key] ?? $default;
    }

    public function setSetting(string $key, $value): void
    {
        $settings = $this->settings ?? [];
        $settings[$key] = $value;
        $this->update(['settings' => $settings]);
    }

    /**
     * Tìm mapping theo platform và variant ID trên sàn
     */
    public static function findByPlatformVariant(string $platform, string $platformVariantId, int $tenantId): ?self
    {
        return self::where('tenant_id', $tenantId)
            ->where('platform', $platform)
            ->where('platform_variant_id', $platformVariantId)
            ->first();
    }

    /**
     * Tìm hoặc tạo mapping mới
     */
    public static function findOrCreateMapping(
        int $tenantId,
        int $variantId,
        string $platform,
        string $platformVariantId,
        array $platformData = []
    ): self {
        return self::firstOrCreate(
            [
                'tenant_id' => $tenantId,
                'platform' => $platform,
                'platform_variant_id' => $platformVariantId,
            ],
            [
                'product_variant_id' => $variantId,
                'platform_product_id' => $platformData['product_id'] ?? null,
                'platform_sku' => $platformData['sku'] ?? null,
                'platform_product_name' => $platformData['name'] ?? null,
                'platform_price' => $platformData['price'] ?? null,
                'status' => self::STATUS_ACTIVE,
            ]
        );
    }
}
