<?php

namespace App\DTO\TikTok;

use Spatie\LaravelData\Data;
use Carbon\Carbon;

/**
 * DTO for TikTok Order data
 */
class TikTokOrderDTO extends Data
{
    public function __construct(
        public readonly string $order_id,
        public readonly string $order_status,
        public readonly ?Carbon $create_time = null,
        public readonly ?Carbon $update_time = null,
        public readonly ?float $total_amount = null,
        public readonly ?string $currency = null,
        public readonly ?string $buyer_user_id = null,
        public readonly ?string $buyer_email = null,
        public readonly ?string $recipient_address = null,
        public readonly ?array $items = null,
        public readonly ?array $fulfillment = null,
        public readonly ?array $raw_data = null,
    ) {}

    public static function fromApiResponse(array $data): self
    {
        return new self(
            order_id: $data['order_id'] ?? $data['id'] ?? '',
            order_status: $data['order_status'] ?? $data['status'] ?? 'unknown',
            create_time: isset($data['create_time']) ? Carbon::parse($data['create_time']) : null,
            update_time: isset($data['update_time']) ? Carbon::parse($data['update_time']) : null,
            total_amount: isset($data['total_amount']) ? (float) $data['total_amount'] : null,
            currency: $data['currency'] ?? null,
            buyer_user_id: $data['buyer_user_id'] ?? null,
            buyer_email: $data['buyer_email'] ?? null,
            recipient_address: isset($data['recipient_address']) ? json_encode($data['recipient_address']) : null,
            items: $data['items'] ?? null,
            fulfillment: $data['fulfillment'] ?? null,
            raw_data: $data,
        );
    }

    public function toArray(): array
    {
        return [
            'order_id' => $this->order_id,
            'order_status' => $this->order_status,
            'create_time' => $this->create_time?->toIso8601String(),
            'update_time' => $this->update_time?->toIso8601String(),
            'total_amount' => $this->total_amount,
            'currency' => $this->currency,
            'buyer_user_id' => $this->buyer_user_id,
            'items' => $this->items,
            'fulfillment' => $this->fulfillment,
        ];
    }
}
