<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $shippingAddress = is_array($this->shipping_address)
            ? $this->shipping_address
            : ($this->shipping_address ? json_decode($this->shipping_address, true) : null);

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'store_id' => $this->store_id,
            'store' => $this->whenLoaded('store', fn() => [
                'id' => $this->store->id,
                'name' => $this->store->name,
                'type' => $this->store->type,
            ]),
            'order_number' => $this->order_number,
            'store_order_id' => $this->store_order_id,
            'external_order_id' => $this->external_order_id,
            'external_platform' => $this->external_platform,
            'status' => $this->status,
            'source' => $this->source,

            'currency' => $this->currency ?? 'VND',
            'subtotal' => (float) $this->subtotal,
            'discount_amount' => (float) $this->discount_amount,
            'shipping_amount' => (float) $this->shipping_amount,
            'tax_amount' => (float) $this->tax_amount,
            'total_amount' => (float) $this->total_amount,

            'customer_name' => $this->customer_name,
            'customer_email' => $this->customer_email,
            'customer_phone' => $this->customer_phone,

            'shipping_address' => $shippingAddress,

            'customer_notes' => $this->customer_notes,
            'seller_note' => $this->seller_note,
            'internal_notes' => $this->internal_notes,

            'order_date' => $this->order_date?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'shipped_at' => $this->shipped_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),

            // TikTok specific data
            'tiktok_data' => $this->tiktok_data,

            // Items
            'items' => $this->whenLoaded('items', fn() => $this->items->map(fn($item) => [
                'id' => $item->id,
                'order_id' => $item->order_id,
                'variant_id' => $item->variant_id,
                'external_item_id' => $item->external_item_id,
                'product_name' => $item->product_name,
                'variant_name' => $item->variant_name,
                'sku' => $item->sku,
                'unit_price' => (float) $item->unit_price,
                'quantity' => (int) $item->quantity,
                'discount_amount' => (float) $item->discount_amount,
                'total_amount' => (float) $item->total_amount,
                'image_url' => $item->image_url,
                'tiktok_sku_info' => $item->tiktok_sku_info,
            ])),

            // Fulfillment
            'fulfillment' => $this->whenLoaded('fulfillment', fn() => $this->fulfillment ? [
                'id' => $this->fulfillment->id,
                'order_id' => $this->fulfillment->order_id,
                'tracking_number' => $this->fulfillment->tracking_number,
                'carrier' => $this->fulfillment->carrier,
                'carrier_id' => $this->fulfillment->carrier_id,
                'status' => $this->fulfillment->status,
                'label_url' => $this->fulfillment->label_url,
                'tracking_url' => $this->fulfillment->tracking_url,
                'shipped_at' => $this->fulfillment->shipped_at?->toIso8601String(),
                'delivered_at' => $this->fulfillment->delivered_at?->toIso8601String(),
                'tiktok_package_data' => $this->fulfillment->tiktok_package_data,
            ] : null),

            // Status history
            'status_history' => $this->whenLoaded('statusHistory', fn() => $this->statusHistory->map(fn($history) => [
                'id' => $history->id,
                'order_id' => $history->order_id,
                'status' => $history->to_status ?? $history->status,
                'from_status' => $history->from_status,
                'to_status' => $history->to_status,
                'notes' => $history->notes,
                'changed_by' => $history->changedBy?->name,
                'created_at' => $history->created_at->toIso8601String(),
            ])),

            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
