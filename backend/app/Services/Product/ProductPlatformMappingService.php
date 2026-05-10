<?php

namespace App\Services\Product;

use App\Models\ProductMappingSyncLog;
use App\Models\ProductPlatformMapping;
use App\Models\ProductVariant;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProductPlatformMappingService
{
    /**
     * Tìm mapping cho một biến thể sản phẩm
     */
    public function findMapping(int $variantId, string $platform): ?ProductPlatformMapping
    {
        return ProductPlatformMapping::where('product_variant_id', $variantId)
            ->where('platform', $platform)
            ->first();
    }

    /**
     * Tìm mapping theo platform variant ID
     */
    public function findByPlatformVariant(string $platform, string $platformVariantId, int $tenantId): ?ProductPlatformMapping
    {
        return ProductPlatformMapping::where('tenant_id', $tenantId)
            ->where('platform', $platform)
            ->where('platform_variant_id', $platformVariantId)
            ->first();
    }

    /**
     * Tạo hoặc cập nhật mapping
     */
    public function createOrUpdateMapping(
        int $tenantId,
        int $variantId,
        string $platform,
        string $platformVariantId,
        array $platformData = [],
        string $matchType = 'manual'
    ): ProductPlatformMapping {
        return DB::transaction(function () use ($tenantId, $variantId, $platform, $platformVariantId, $platformData, $matchType) {
            $mapping = ProductPlatformMapping::updateOrCreate(
                [
                    'tenant_id' => $tenantId,
                    'platform' => $platform,
                    'platform_variant_id' => $platformVariantId,
                ],
                [
                    'product_variant_id' => $variantId,
                    'platform_product_id' => $platformData['product_id'] ?? null,
                    'platform_sku' => $platformData['sku'] ?? null,
                    'platform_product_name' => $platformData['name'] ?? null,
                    'platform_image_url' => $platformData['image_url'] ?? null,
                    'platform_price' => $platformData['price'] ?? null,
                    'status' => ProductPlatformMapping::STATUS_ACTIVE,
                    'last_synced_at' => now(),
                    'match_type' => $matchType,
                    'platform_data' => $platformData,
                ]
            );

            return $mapping;
        });
    }

    /**
     * Tự động ghép nối sản phẩm dựa trên SKU
     */
    public function autoMatchBySku(int $tenantId, string $platform, string $platformSku, int $variantId): ?ProductPlatformMapping
    {
        $variant = ProductVariant::find($variantId);
        if (!$variant || $variant->sku !== $platformSku) {
            return null;
        }

        return $this->createOrUpdateMapping(
            $tenantId,
            $variantId,
            $platform,
            $platformSku,
            [
                'sku' => $platformSku,
                'name' => $variant->product?->name,
            ],
            ProductPlatformMapping::MATCH_EXACT_SKU
        );
    }

    /**
     * Tự động ghép nối dựa trên tên sản phẩm (fuzzy match)
     */
    public function autoMatchByName(int $tenantId, string $platform, string $productName, int $variantId, float $minConfidence = 70): ?ProductPlatformMapping
    {
        $variant = ProductVariant::find($variantId);
        if (!$variant) {
            return null;
        }

        $internalName = $variant->product?->name ?? '';
        $confidence = $this->calculateSimilarity($productName, $internalName);

        if ($confidence < $minConfidence) {
            return null;
        }

        return $this->createOrUpdateMapping(
            $tenantId,
            $variantId,
            $platform,
            Str::random(20), // Platform variant ID tạm thời
            [
                'name' => $productName,
            ],
            ProductPlatformMapping::MATCH_SIMILAR_NAME
        );
    }

    /**
     * Tính độ tương đồng giữa 2 chuỗi (Levenshtein)
     */
    protected function calculateSimilarity(string $str1, string $str2): float
    {
        $str1 = trim(strtolower($str1));
        $str2 = trim(strtolower($str2));

        if ($str1 === $str2) {
            return 100;
        }

        $similarity = 0;
        similar_text($str1, $str2, $similarity);

        return round($similarity, 2);
    }

    /**
     * Ghép nối hàng loạt cho tất cả sản phẩm trên một sàn
     */
    public function bulkMatch(
        int $tenantId,
        string $platform,
        array $platformProducts,
        string $matchField = 'sku',
        float $minConfidence = 70
    ): array {
        $results = [
            'total' => count($platformProducts),
            'matched' => 0,
            'unmatched' => 0,
            'errors' => [],
        ];

        $variants = ProductVariant::whereHas('product', function ($q) use ($tenantId) {
            $q->where('tenant_id', $tenantId);
        })->with('product')->get()->keyBy(function ($variant) use ($matchField) {
            return $matchField === 'sku' ? $variant->sku : Str::slug($variant->product?->name ?? '');
        });

        foreach ($platformProducts as $platformProduct) {
            try {
                $matchKey = $matchField === 'sku'
                    ? ($platformProduct['sku'] ?? null)
                    : Str::slug($platformProduct['name'] ?? '');

                if (!$matchKey) {
                    continue;
                }

                $variant = $variants->get($matchKey);

                if ($variant) {
                    $this->createOrUpdateMapping(
                        $tenantId,
                        $variant->id,
                        $platform,
                        $platformProduct['variant_id'] ?? $platformProduct['id'] ?? Str::random(20),
                        $platformProduct,
                        $matchField === 'sku' ? ProductPlatformMapping::MATCH_EXACT_SKU : ProductPlatformMapping::MATCH_SIMILAR_NAME
                    );
                    $results['matched']++;
                } else {
                    $results['unmatched']++;
                }
            } catch (\Exception $e) {
                $results['errors'][] = [
                    'product' => $platformProduct['name'] ?? 'Unknown',
                    'error' => $e->getMessage(),
                ];
            }
        }

        return $results;
    }

    /**
     * Lấy danh sách mapping của một tenant
     */
    public function getMappings(int $tenantId, ?string $platform = null, int $perPage = 20): \Illuminate\Pagination\LengthAwarePaginator
    {
        $query = ProductPlatformMapping::where('tenant_id', $tenantId)
            ->with(['productVariant.product']);

        if ($platform) {
            $query->where('platform', $platform);
        }

        return $query->orderBy('created_at', 'desc')->paginate($perPage);
    }

    /**
     * Xóa mapping
     */
    public function deleteMapping(int $mappingId): bool
    {
        $mapping = ProductPlatformMapping::find($mappingId);
        if ($mapping) {
            $mapping->delete();
            return true;
        }
        return false;
    }

    /**
     * Cập nhật stock trên sàn từ hệ thống
     */
    public function syncStockToPlatform(ProductPlatformMapping $mapping, int $stock): bool
    {
        try {
            $mapping->update(['platform_stock' => $stock]);

            // TODO: Gọi API của platform để cập nhật stock
            // $this->updatePlatformStock($mapping, $stock);

            return true;
        } catch (\Exception $e) {
            $mapping->markAsError($e->getMessage());
            return false;
        }
    }

    /**
     * Cập nhật giá trên sàn từ hệ thống
     */
    public function syncPriceToPlatform(ProductPlatformMapping $mapping, float $price): bool
    {
        try {
            $mapping->update(['platform_price' => $price]);

            // TODO: Gọi API của platform để cập nhật giá
            // $this->updatePlatformPrice($mapping, $price);

            return true;
        } catch (\Exception $e) {
            $mapping->markAsError($e->getMessage());
            return false;
        }
    }

    /**
     * Lấy thống kê mapping
     */
    public function getStats(int $tenantId): array
    {
        $total = ProductPlatformMapping::where('tenant_id', $tenantId)->count();
        $active = ProductPlatformMapping::where('tenant_id', $tenantId)->active()->count();
        $errors = ProductPlatformMapping::where('tenant_id', $tenantId)->where('status', ProductPlatformMapping::STATUS_ERROR)->count();

        $byPlatform = ProductPlatformMapping::where('tenant_id', $tenantId)
            ->selectRaw('platform, COUNT(*) as count')
            ->groupBy('platform')
            ->pluck('count', 'platform')
            ->toArray();

        return [
            'total' => $total,
            'active' => $active,
            'errors' => $errors,
            'by_platform' => $byPlatform,
        ];
    }

    /**
     * Tạo log đồng bộ
     */
    public function createSyncLog(
        int $tenantId,
        string $platform,
        string $action,
        bool $success = true,
        ?string $errorMessage = null,
        int $itemsSynced = 0
    ): ProductMappingSyncLog {
        return ProductMappingSyncLog::create([
            'tenant_id' => $tenantId,
            'platform' => $platform,
            'action' => $action,
            'status' => $success ? ProductMappingSyncLog::STATUS_SUCCESS : ProductMappingSyncLog::STATUS_FAILED,
            'error_message' => $errorMessage,
            'items_synced' => $itemsSynced,
        ]);
    }
}
