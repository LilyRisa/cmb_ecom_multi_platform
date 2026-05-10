<?php

namespace App\DTO\TikTok;

use Spatie\LaravelData\Data;

/**
 * DTO for TikTok OAuth callback response
 */
class TikTokCallbackDTO extends Data
{
    public function __construct(
        public readonly bool $success,
        public readonly ?int $shop_id = null,
        public readonly ?string $shop_name = null,
        public readonly ?string $seller_id = null,
        public readonly ?string $seller_name = null,
        public readonly ?string $message = null,
    ) {}

    public static function success(
        string $shopId,
        string $shopName,
        ?string $sellerId = null,
        ?string $sellerName = null
    ): self {
        return new self(
            success: true,
            shop_id: $shopId,
            shop_name: $shopName,
            seller_id: $sellerId,
            seller_name: $sellerName,
            message: 'Successfully connected to TikTok Shop',
        );
    }

    public static function error(string $message): self
    {
        return new self(
            success: false,
            message: $message,
        );
    }

    public function toArray(): array
    {
        return [
            'success' => $this->success,
            'shop_id' => $this->shop_id,
            'shop_name' => $this->shop_name,
            'seller_id' => $this->seller_id,
            'seller_name' => $this->seller_name,
            'message' => $this->message,
        ];
    }
}
