<?php

namespace App\DTO\TikTok;

use Spatie\LaravelData\Data;
use Carbon\Carbon;

/**
 * DTO for TikTok Shop data
 */
class TikTokShopDTO extends Data
{
    public function __construct(
        public readonly int $id,
        public readonly string $shop_id,
        public readonly string $shop_name,
        public readonly ?string $seller_id = null,
        public readonly ?string $seller_name = null,
        public readonly string $status = 'active',
        public readonly ?string $shop_cipher = null,
        public readonly ?Carbon $access_token_expired_at = null,
        public readonly ?Carbon $refresh_token_expired_at = null,
        public readonly ?Carbon $last_sync_at = null,
        public readonly bool $needs_refresh = false,
    ) {}

    public static function fromModel(\App\Models\TikTokShop $model): self
    {
        return new self(
            id: $model->id,
            shop_id: $model->shop_id,
            shop_name: $model->shop_name ?? '',
            seller_id: $model->seller_id,
            seller_name: $model->seller_name,
            status: $model->status,
            shop_cipher: $model->shop_cipher,
            access_token_expired_at: $model->access_token_expired_at,
            refresh_token_expired_at: $model->refresh_token_expired_at,
            last_sync_at: $model->last_sync_at,
            needs_refresh: $model->needsRefresh(),
        );
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && !$this->needs_refresh;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'shop_id' => $this->shop_id,
            'shop_name' => $this->shop_name,
            'seller_id' => $this->seller_id,
            'seller_name' => $this->seller_name,
            'status' => $this->status,
            'shop_cipher' => $this->shop_cipher,
            'access_token_expired_at' => $this->access_token_expired_at?->toIso8601String(),
            'refresh_token_expired_at' => $this->refresh_token_expired_at?->toIso8601String(),
            'last_sync_at' => $this->last_sync_at?->toIso8601String(),
            'needs_refresh' => $this->needs_refresh,
        ];
    }
}
