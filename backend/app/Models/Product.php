<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Product extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'sku',
        'description',
        'cost_price',
        'selling_price',
        'status',
        'category',
        'weight',
        'attributes',
        'tags',
        'notes',
    ];

    protected $casts = [
        'cost_price' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'weight' => 'decimal:3',
        'attributes' => 'array',
        'tags' => 'array',
    ];

    public const STATUS_DRAFT = 'draft';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_ARCHIVED = 'archived';

    public static function generateSku(string $name): string
    {
        $prefix = strtoupper(substr(Str::slug($name), 0, 6));
        $random = strtoupper(Str::random(4));
        return "{$prefix}-{$random}";
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function primaryImage()
    {
        return $this->hasOne(ProductImage::class)->where('is_primary', true);
    }

    public function inventories(): HasMany
    {
        return $this->hasManyThrough(
            Inventory::class,
            ProductVariant::class,
            'product_id',
            'variant_id'
        );
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeDraft($query)
    {
        return $query->where('status', self::STATUS_DRAFT);
    }

    public function scopeArchived($query)
    {
        return $query->where('status', self::STATUS_ARCHIVED);
    }

    public function scopeByCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    public function scopeSearch($query, string $term)
    {
        return $query->where(function ($q) use ($term) {
            $q->where('name', 'like', "%{$term}%")
              ->orWhere('sku', 'like', "%{$term}%");
        });
    }

    public function hasVariants(): bool
    {
        return $this->variants()->exists();
    }

    public function totalStock(): int
    {
        return $this->variants->sum(function ($variant) {
            return $variant->inventories->sum('quantity');
        });
    }

    public function getTotalCostPrice(): ?float
    {
        if ($this->cost_price !== null) {
            return (float) $this->cost_price;
        }
        $variantPrices = $this->variants->pluck('cost_price')->filter();
        return $variantPrices->isNotEmpty() ? $variantPrices->avg() : null;
    }

    public function getTotalSellingPrice(): ?float
    {
        if ($this->selling_price !== null) {
            return (float) $this->selling_price;
        }
        $variantPrices = $this->variants->pluck('selling_price')->filter();
        return $variantPrices->isNotEmpty() ? $variantPrices->min() : null;
    }
}
