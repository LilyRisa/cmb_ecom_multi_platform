<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Inventory extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'inventory';

    protected $fillable = [
        'variant_id',
        'warehouse_id',
        'quantity',
        'reserved_quantity',
        'reorder_level',
        'low_stock_threshold',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'reserved_quantity' => 'integer',
        'reorder_level' => 'integer',
        'low_stock_threshold' => 'integer',
    ];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class, 'variant_id', 'variant_id')
            ->where('warehouse_id', $this->warehouse_id);
    }

    public function getAvailableAttribute(): int
    {
        return $this->quantity - $this->reserved_quantity;
    }

    public function getIsLowStockAttribute(): bool
    {
        return $this->quantity <= $this->low_stock_threshold;
    }

    public function getIsBelowReorderLevelAttribute(): bool
    {
        return $this->quantity <= $this->reorder_level;
    }

    public function hasStock(int $quantity = 1): bool
    {
        return $this->available >= $quantity;
    }

    public function reserve(int $quantity): void
    {
        if ($quantity > $this->available) {
            throw new \Exception('Insufficient stock available for reservation');
        }
        $this->increment('reserved_quantity', $quantity);
    }

    public function release(int $quantity): void
    {
        $this->decrement('reserved_quantity', min($quantity, $this->reserved_quantity));
    }

    public function consume(int $quantity): void
    {
        if ($quantity > $this->reserved_quantity) {
            throw new \Exception('Insufficient reserved stock');
        }
        $this->decrement('quantity', $quantity);
        $this->decrement('reserved_quantity', $quantity);
    }

    public function scopeLowStock($query)
    {
        return $query->whereRaw('quantity <= low_stock_threshold');
    }

    public function scopeBelowReorderLevel($query)
    {
        return $query->whereRaw('quantity <= reorder_level');
    }

    public function scopeForWarehouse($query, int $warehouseId)
    {
        return $query->where('warehouse_id', $warehouseId);
    }

    public function scopeForVariant($query, int $variantId)
    {
        return $query->where('variant_id', $variantId);
    }
}
