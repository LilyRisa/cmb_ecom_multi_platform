<?php

namespace App\DTO\TikTok;

use Spatie\LaravelData\Data;

/**
 * DTO for TikTok OAuth token response
 */
class TikTokTokenDTO extends Data
{
    public function __construct(
        public readonly string $access_token,
        public readonly ?string $refresh_token = null,
        public readonly int $expires_in = 7200,
        public readonly int $refresh_token_expires_in = 86400,
        public readonly ?string $token_type = 'Bearer',
        public readonly ?string $shop_id = null,
        public readonly ?string $shop_name = null,
        public readonly ?string $seller_id = null,
        public readonly ?string $seller_name = null,
    ) {}

    public static function fromApiResponse(array $data): self
    {
        return new self(
            access_token: $data['access_token'],
            refresh_token: $data['refresh_token'] ?? null,
            expires_in: $data['expires_in'] ?? 7200,
            refresh_token_expires_in: $data['refresh_token_expires_in'] ?? 86400,
            token_type: $data['token_type'] ?? 'Bearer',
            shop_id: $data['shop_id'] ?? null,
            shop_name: $data['shop_name'] ?? null,
            seller_id: $data['seller_id'] ?? null,
            seller_name: $data['seller_name'] ?? null,
        );
    }

    public function toArray(): array
    {
        return [
            'access_token' => $this->access_token,
            'refresh_token' => $this->refresh_token,
            'expires_in' => $this->expires_in,
            'refresh_token_expires_in' => $this->refresh_token_expires_in,
            'shop_id' => $this->shop_id,
            'shop_name' => $this->shop_name,
            'seller_id' => $this->seller_id,
            'seller_name' => $this->seller_name,
        ];
    }
}
