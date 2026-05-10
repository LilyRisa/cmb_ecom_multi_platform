<?php

namespace App\Services\Product;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductImage;
use App\Services\Inventory\InventoryService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class ProductService
{
    public function __construct(
        private InventoryService $inventoryService
    ) {}

    public function list(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Product::query()
            ->with(['images', 'variants'])
            ->byTenant();

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['category'])) {
            $query->where('category', $filters['category']);
        }

        if (!empty($filters['search'])) {
            $query->search($filters['search']);
        }

        return $query->orderBy('created_at', 'desc')->paginate($perPage);
    }

    public function create(array $data): Product
    {
        return DB::transaction(function () use ($data) {
            $product = Product::create([
                'tenant_id' => tenant()->id,
                'name' => $data['name'],
                'sku' => $data['sku'] ?? Product::generateSku($data['name']),
                'description' => $data['description'] ?? null,
                'cost_price' => $data['cost_price'] ?? null,
                'selling_price' => $data['selling_price'] ?? null,
                'status' => $data['status'] ?? Product::STATUS_DRAFT,
                'category' => $data['category'] ?? null,
                'weight' => $data['weight'] ?? null,
                'attributes' => $data['attributes'] ?? null,
                'tags' => $data['tags'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            if (!empty($data['variants'])) {
                $this->syncVariants($product, $data['variants']);
            }

            if (!empty($data['images'])) {
                $this->syncImages($product, $data['images'], $data['primary_image_index'] ?? null);
            }

            return $product->load(['variants', 'images']);
        });
    }

    public function update(Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data) {
            $product->update(array_filter([
                'name' => $data['name'] ?? null,
                'sku' => $data['sku'] ?? null,
                'description' => $data['description'] ?? null,
                'cost_price' => $data['cost_price'] ?? null,
                'selling_price' => $data['selling_price'] ?? null,
                'status' => $data['status'] ?? null,
                'category' => $data['category'] ?? null,
                'weight' => $data['weight'] ?? null,
                'attributes' => $data['attributes'] ?? null,
                'tags' => $data['tags'] ?? null,
                'notes' => $data['notes'] ?? null,
            ], fn($v) => $v !== null));

            if (array_key_exists('variants', $data)) {
                $this->syncVariants($product, $data['variants']);
            }

            if (array_key_exists('images', $data)) {
                $this->syncImages($product, $data['images'], $data['primary_image_index'] ?? null);
            }

            return $product->fresh(['variants', 'images']);
        });
    }

    public function delete(Product $product): bool
    {
        return DB::transaction(function () use ($product) {
            $product->variants()->each(function ($variant) {
                $variant->inventories()->delete();
                $variant->inventories()->delete();
            });

            $product->images()->delete();
            $product->variants()->delete();

            return $product->delete();
        });
    }

    public function duplicate(Product $product): Product
    {
        return DB::transaction(function () use ($product) {
            $newProduct = $product->replicate();
            $newProduct->sku = Product::generateSku($product->name);
            $newProduct->status = Product::STATUS_DRAFT;
            $newProduct->save();

            foreach ($product->variants as $variant) {
                $newVariant = $variant->replicate();
                $newVariant->product_id = $newProduct->id;
                $newVariant->sku = ProductVariant::generateSku($newProduct, $variant->options ?? []);
                $newVariant->save();
            }

            foreach ($product->images as $image) {
                $newImage = $image->replicate();
                $newImage->product_id = $newProduct->id;
                $newImage->save();
            }

            return $newProduct->load(['variants', 'images']);
        });
    }

    public function syncVariants(Product $product, array $variants): void
    {
        $product->variants()->whereNotIn('id', collect($variants)->pluck('id')->filter())->delete();

        foreach ($variants as $index => $variantData) {
            if (!empty($variantData['id'])) {
                $variant = $product->variants()->find($variantData['id']);
                if ($variant) {
                    $variant->update(array_filter([
                        'name' => $variantData['name'] ?? null,
                        'sku' => $variantData['sku'] ?? null,
                        'barcode' => $variantData['barcode'] ?? null,
                        'cost_price' => $variantData['cost_price'] ?? null,
                        'selling_price' => $variantData['selling_price'] ?? null,
                        'weight' => $variantData['weight'] ?? null,
                        'options' => $variantData['options'] ?? null,
                        'is_active' => $variantData['is_active'] ?? null,
                        'sort_order' => $index,
                    ], fn($v) => $v !== null));
                }
            } else {
                $product->variants()->create([
                    'name' => $variantData['name'] ?? ProductVariant::generateVariantName($variantData['options'] ?? []),
                    'sku' => $variantData['sku'] ?? ProductVariant::generateSku($product, $variantData['options'] ?? []),
                    'barcode' => $variantData['barcode'] ?? null,
                    'cost_price' => $variantData['cost_price'] ?? null,
                    'selling_price' => $variantData['selling_price'] ?? null,
                    'weight' => $variantData['weight'] ?? null,
                    'options' => $variantData['options'] ?? null,
                    'is_active' => $variantData['is_active'] ?? true,
                    'sort_order' => $index,
                ]);
            }
        }
    }

    public function generateVariants(Product $product, array $optionValues): array
    {
        $options = [];
        foreach ($optionValues as $optionName => $values) {
            $options[] = collect($values)->map(fn($v) => [$optionName => $v])->toArray();
        }

        $combinations = [[]];
        foreach ($options as $optionGroup) {
            $combinations = array_merge(
                array_map(fn($combo) => array_merge($combo, $optionGroup), $combinations),
                []
            );
            foreach ($optionGroup as $value) {
                foreach ($combinations as $existingCombo) {
                    $combinations[] = array_merge($existingCombo, [$value]);
                }
            }
        }

        return array_map(function ($combo) use ($product) {
            $flatOptions = array_merge(...$combo);
            return [
                'name' => ProductVariant::generateVariantName($flatOptions),
                'options' => $flatOptions,
                'sku' => ProductVariant::generateSku($product, $flatOptions),
            ];
        }, array_filter($combinations));
    }

    public function syncImages(Product $product, array $images, ?int $primaryIndex = null): void
    {
        $product->images()->delete();

        foreach ($images as $index => $imageUrl) {
            $product->images()->create([
                'url' => is_array($imageUrl) ? $imageUrl['url'] : $imageUrl,
                'alt_text' => is_array($imageUrl) ? $imageUrl['alt_text'] ?? null : null,
                'sort_order' => $index,
                'is_primary' => ($primaryIndex === null && $index === 0) || $primaryIndex === $index,
            ]);
        }
    }

    public function getVariant(Product $product, int $variantId): ?ProductVariant
    {
        return $product->variants()->find($variantId);
    }

    public function addVariant(Product $product, array $data): ProductVariant
    {
        return $product->variants()->create([
            'name' => $data['name'] ?? ProductVariant::generateVariantName($data['options'] ?? []),
            'sku' => $data['sku'] ?? ProductVariant::generateSku($product, $data['options'] ?? []),
            'barcode' => $data['barcode'] ?? null,
            'cost_price' => $data['cost_price'] ?? null,
            'selling_price' => $data['selling_price'] ?? null,
            'weight' => $data['weight'] ?? null,
            'options' => $data['options'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);
    }

    public function updateVariant(ProductVariant $variant, array $data): ProductVariant
    {
        $variant->update(array_filter([
            'name' => $data['name'] ?? null,
            'sku' => $data['sku'] ?? null,
            'barcode' => $data['barcode'] ?? null,
            'cost_price' => $data['cost_price'] ?? null,
            'selling_price' => $data['selling_price'] ?? null,
            'weight' => $data['weight'] ?? null,
            'options' => $data['options'] ?? null,
            'is_active' => $data['is_active'] ?? null,
        ], fn($v) => $v !== null));

        return $variant;
    }

    public function deleteVariant(ProductVariant $variant): bool
    {
        if ($variant->inventories()->exists()) {
            $variant->inventories()->delete();
        }
        return $variant->delete();
    }

    public function getCategories(Product $product): array
    {
        return Product::byTenant()
            ->whereNotNull('category')
            ->distinct()
            ->pluck('category')
            ->toArray();
    }

    public function getStockSummary(Product $product): array
    {
        $totalStock = 0;
        $availableStock = 0;
        $lowStockCount = 0;

        foreach ($product->variants as $variant) {
            foreach ($variant->inventories as $inventory) {
                $totalStock += $inventory->quantity;
                $availableStock += $inventory->available;
                if ($inventory->is_low_stock) {
                    $lowStockCount++;
                }
            }
        }

        return [
            'total_stock' => $totalStock,
            'available_stock' => $availableStock,
            'reserved_stock' => $totalStock - $availableStock,
            'low_stock_variants' => $lowStockCount,
        ];
    }
}
