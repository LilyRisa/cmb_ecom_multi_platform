<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'variant_id',
        'external_item_id',
        'product_name',
        'variant_name',
        'sku',
        'quantity',
        'unit_price',
        'discount_amount',
        'total_amount',
        'image_url',
        'tiktok_sku_info',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'quantity' => 'integer',
        'tiktok_sku_info' => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function getSubtotalAttribute(): float
    {
        return (float) $this->unit_price * $this->quantity;
    }

    public function calculateTotal(): float
    {
        return ($this->unit_price * $this->quantity) - $this->discount_amount;
    }

    public function getFormattedPrice(): string
    {
        return number_format($this->unit_price, 0, ',', '.') . ' đ';
    }

    public function getFormattedTotal(): string
    {
        return number_format($this->total_amount, 0, ',', '.') . ' đ';
    }
}
