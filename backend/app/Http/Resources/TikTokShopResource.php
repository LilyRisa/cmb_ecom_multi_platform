<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TikTokShopResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'shop_id' => $this->shop_id,
            'shop_name' => $this->shop_name,
            'seller_id' => $this->seller_id,
            'seller_name' => $this->seller_name,
            'status' => $this->status,
            'is_active' => $this->isActive(),
            'is_token_expired' => $this->isTokenExpired(),
            'needs_refresh' => $this->needsRefresh(),
            'can_refresh' => $this->canRefreshToken(),
            'access_token_expired_at' => $this->access_token_expired_at?->toIso8601String(),
            'refresh_token_expired_at' => $this->refresh_token_expired_at?->toIso8601String(),
            'permissions' => $this->permissions,
            'last_sync_at' => $this->last_sync_at?->toIso8601String(),
            'last_order_sync_at' => $this->last_order_sync_at?->toIso8601String(),
            'last_product_sync_at' => $this->last_product_sync_at?->toIso8601String(),
            'webhook_enabled' => $this->webhook_enabled,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
