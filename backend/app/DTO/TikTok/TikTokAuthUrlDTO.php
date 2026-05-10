<?php

namespace App\DTO\TikTok;

use Spatie\LaravelData\Data;

/**
 * DTO for TikTok OAuth authorization URL response
 */
class TikTokAuthUrlDTO extends Data
{
    public function __construct(
        public readonly string $auth_url,
        public readonly string $state,
        public readonly int $expires_in = 600,
    ) {}

    public static function fromState(string $state, string $authUrl): self
    {
        return new self(
            auth_url: $authUrl,
            state: $state,
            expires_in: 600, // 10 minutes
        );
    }
}
