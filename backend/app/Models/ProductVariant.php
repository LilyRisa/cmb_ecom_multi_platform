<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class ProductVariant extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'product_id',
        'name',
        'sku',
        'barcode',
        'cost_price',
        'selling_price',
        'weight',
        'options',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'cost_price' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'weight' => 'decimal:3',
        'options' => 'array',
        'is_active' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class);
    }

    public function inventories(): HasMany
    {
        return $this->hasMany(Inventory::class);
    }

    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public static function generateSku(Product $product, array $options = []): string
    {
        $prefix = strtoupper(substr(Str::slug($product->name), 0, 4));
        $optionParts = collect($options)->values()->take(2)->map(fn($v) => strtoupper(substr($v, 0, 2)))->implode('');
        $random = strtoupper(Str::random(3));
        return "{$prefix}-{$optionParts}-{$random}";
    }

    public static function generateVariantName(array $options): string
    {
        return collect($options)->values()->implode(' / ');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function getAvailableStock(): int
    {
        return $this->inventories->sum(fn($inv) => $inv->quantity - $inv->reserved_quantity);
    }

    public function getTotalStock(): int
    {
        return $this->inventories->sum('quantity');
    }

    public function getCostPrice(): ?float
    {
        if ($this->cost_price !== null) {
            return (float) $this->cost_price;
        }
        return $this->product?->cost_price ? (float) $this->product->cost_price : null;
    }

    public function getSellingPrice(): ?float
    {
        if ($this->selling_price !== null) {
            return (float) $this->selling_price;
        }
        return $this->product?->selling_price ? (float) $this->product->selling_price : null;
    }

    public function getMargin(): ?float
    {
        $cost = $this->getCostPrice();
        $selling = $this->getSellingPrice();
        if ($cost && $selling) {
            return round((($selling - $cost) / $selling) * 100, 2);
        }
        return null;
    }
}
