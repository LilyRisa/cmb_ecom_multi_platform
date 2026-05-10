<?php

namespace App\Services\Integration\TikTok;

use App\Models\Store;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductImage;
use App\Models\StoreConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Carbon\Carbon;

class TikTokProductSyncService
{
    private TikTokStoreAdapter $adapter;
    private int $batchSize;

    public function __construct(?TikTokStoreAdapter $adapter = null)
    {
        $this->adapter = $adapter ?? new TikTokStoreAdapter();
        $this->batchSize = config('tiktok.sync.product_batch_size', 20);
    }

    /**
     * Set store to sync products from
     */
    public function setStore(Store $store): self
    {
        $this->adapter->setStore($store);
        return $this;
    }

    /**
     * Sync products from TikTok
     */
    public function syncProducts(?Carbon $since = null): array
    {
        if (!$this->adapter->isConnected()) {
            return [
                'success' => false,
                'error' => 'Store not connected to TikTok',
                'synced' => 0,
                'created' => 0,
                'updated' => 0,
            ];
        }

        // Check and refresh token if needed
        if ($this->adapter->needsTokenRefresh()) {
            $this->adapter->refreshToken();
        }

        $results = [
            'success' => true,
            'synced' => 0,
            'created' => 0,
            'updated' => 0,
            'errors' => [],
        ];

        try {
            $products = $this->fetchProducts();

            foreach ($products as $productData) {
                try {
                    $result = $this->syncProduct($productData);
                    if ($result['created']) {
                        $results['created']++;
                    } elseif ($result['updated']) {
                        $results['updated']++;
                    }
                    $results['synced']++;
                } catch (\Exception $e) {
                    $results['errors'][] = [
                        'product_id' => $productData['product_id'] ?? 'unknown',
                        'error' => $e->getMessage(),
                    ];
                    Log::error('TikTok product sync error', [
                        'product_id' => $productData['product_id'] ?? 'unknown',
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            // Update last sync time
            $this->updateLastSyncTime();
        } catch (\Exception $e) {
            $results['success'] = false;
            $results['error'] = $e->getMessage();
            Log::error('TikTok product sync failed', [
                'store_id' => $this->adapter->getConnection()?->store_id,
                'error' => $e->getMessage(),
            ]);
        }

        return $results;
    }

    /**
     * Fetch products from TikTok API
     */
    protected function fetchProducts(): array
    {
        $allProducts = [];
        $pageToken = null;

        do {
            $params = [
                'page_size' => $this->batchSize,
            ];

            if ($pageToken) {
                $params['page_token'] = $pageToken;
            }

            $response = $this->adapter->getApiClient()->getProducts($params);

            $products = $response['products'] ?? [];
            $allProducts = array_merge($allProducts, $products);

            $pageToken = $response['next_page_token'] ?? null;

        } while ($pageToken && count($allProducts) < 500); // Limit to 500 products per sync

        return $allProducts;
    }

    /**
     * Sync a single product
     */
    protected function syncProduct(array $productData): array
    {
        $productId = $productData['product_id'] ?? null;
        if (!$productId) {
            throw new \Exception('Product ID is required');
        }

        $storeId = $this->adapter->getConnection()?->store_id;

        // Check if product already exists
        $existingProduct = Product::where('external_id', $productId)
            ->where('store_id', $storeId)
            ->first();

        return DB::transaction(function () use ($productData, $existingProduct, $storeId) {
            if ($existingProduct) {
                return $this->updateProduct($existingProduct, $productData);
            } else {
                return $this->createProduct($productData, $storeId);
            }
        });
    }

    /**
     * Create a new product from TikTok data
     */
    protected function createProduct(array $productData, ?int $storeId): array
    {
        $store = Store::find($storeId);
        if (!$store) {
            throw new \Exception('Store not found');
        }

        $product = Product::create([
            'tenant_id' => $store->tenant_id,
            'store_id' => $store->id,
            'external_id' => $productData['product_id'],
            'external_platform' => 'tiktok',
            'sku' => $productData['sku'] ?? $productData['product_id'],
            'name' => $productData['product_name'] ?? $productData['title'] ?? 'Unknown Product',
            'description' => $productData['description'] ?? null,
            'category' => $productData['category'] ?? null,
            'status' => $this->mapProductStatus($productData['status'] ?? 'active'),
            'price' => $productData['price'] ?? $productData['min_price'] ?? 0,
            'cost_price' => $productData['cost_price'] ?? null,
            'weight' => $productData['weight'] ?? null,
            'length' => $productData['dimension']['length'] ?? null,
            'width' => $productData['dimension']['width'] ?? null,
            'height' => $productData['dimension']['height'] ?? null,
            'metadata' => json_encode([
                'tiktok_category_id' => $productData['category_id'] ?? null,
                'brand' => $productData['brand'] ?? null,
                'original_url' => $productData['share_url'] ?? null,
            ]),
        ]);

        // Sync images
        $this->syncProductImages($product, $productData['images'] ?? []);

        // Sync variants
        $this->syncProductVariants($product, $productData['skus'] ?? []);

        return ['created' => true, 'updated' => false, 'product_id' => $product->id];
    }

    /**
     * Update existing product with TikTok data
     */
    protected function updateProduct(Product $product, array $productData): array
    {
        $wasUpdated = false;

        $updateData = [
            'name' => $productData['product_name'] ?? $productData['title'] ?? $product->name,
            'description' => $productData['description'] ?? $product->description,
            'category' => $productData['category'] ?? $product->category,
            'status' => $this->mapProductStatus($productData['status'] ?? 'active'),
            'price' => $productData['price'] ?? $productData['min_price'] ?? $product->price,
        ];

        // Check if any field changed
        foreach ($updateData as $key => $value) {
            if ($product->{$key} !== $value) {
                $wasUpdated = true;
                break;
            }
        }

        if ($wasUpdated) {
            $product->update($updateData);
        }

        // Update images if changed
        if (!empty($productData['images'])) {
            $this->syncProductImages($product, $productData['images']);
        }

        // Update variants if changed
        if (!empty($productData['skus'])) {
            $this->syncProductVariants($product, $productData['skus']);
        }

        return [
            'created' => false,
            'updated' => $wasUpdated,
            'product_id' => $product->id,
        ];
    }

    /**
     * Sync product images
     */
    protected function syncProductImages(Product $product, array $images): void
    {
        if (empty($images)) {
            return;
        }

        // Get existing image URLs
        $existingUrls = $product->images()->pluck('url')->toArray();
        $newUrls = array_column($images, 'url');

        // Delete removed images
        $removedUrls = array_diff($existingUrls, $newUrls);
        if (!empty($removedUrls)) {
            $product->images()->whereIn('url', $removedUrls)->delete();
        }

        // Add new images
        foreach ($images as $index => $imageData) {
            $url = $imageData['url'] ?? null;
            if (!$url || in_array($url, $existingUrls)) {
                continue;
            }

            ProductImage::create([
                'product_id' => $product->id,
                'url' => $url,
                'alt' => $imageData['alt'] ?? null,
                'position' => $index,
                'is_primary' => $index === 0,
            ]);
        }
    }

    /**
     * Sync product variants (SKUs)
     */
    protected function syncProductVariants(Product $product, array $skus): void
    {
        if (empty($skus)) {
            return;
        }

        // Get existing variant SKUs
        $existingSkus = $product->variants()->pluck('sku')->toArray();
        $newSkus = array_column($skus, 'sku_id');

        // Delete removed variants
        $removedSkus = array_diff($existingSkus, $newSkus);
        if (!empty($removedSkus)) {
            $product->variants()->whereIn('sku', $removedSkus)->delete();
        }

        // Update or create variants
        foreach ($skus as $skuData) {
            $sku = $skuData['sku_id'] ?? null;
            if (!$sku) {
                continue;
            }

            $variantData = [
                'sku' => $sku,
                'external_id' => $skuData['sku_id'],
                'name' => $skuData['sku_name'] ?? $skuData['sku_code'] ?? $sku,
                'price' => $skuData['price'] ?? $skuData['sell_price'] ?? $product->price,
                'cost_price' => $skuData['cost_price'] ?? null,
                'weight' => $skuData['weight'] ?? $product->weight,
                'stock' => $skuData['stock'] ?? 0,
                'status' => ($skuData['status'] ?? 'active') === 'active' ? 'active' : 'inactive',
                'options' => json_encode($skuData['specs'] ?? []),
            ];

            $existingVariant = $product->variants()->where('sku', $sku)->first();

            if ($existingVariant) {
                $existingVariant->update(array_filter($variantData, fn($v) => $v !== null));
            } else {
                $product->variants()->create($variantData);
            }
        }
    }

    /**
     * Map TikTok product status to internal status
     */
    protected function mapProductStatus(string $tiktokStatus): string
    {
        $statusMap = [
            'active' => 'active',
            'inactive' => 'inactive',
            'deleted' => 'deleted',
            'pending' => 'draft',
            'draft' => 'draft',
            'published' => 'active',
            'unpublished' => 'inactive',
        ];

        return $statusMap[strtolower($tiktokStatus)] ?? 'active';
    }

    /**
     * Get last sync time
     */
    protected function getLastSyncTime(): ?Carbon
    {
        $connection = $this->adapter->getConnection();
        if (!$connection || !$connection->last_product_sync_at) {
            return null;
        }

        return $connection->last_product_sync_at;
    }

    /**
     * Update last sync time
     */
    protected function updateLastSyncTime(): void
    {
        $connection = $this->adapter->getConnection();
        if ($connection) {
            $connection->update(['last_product_sync_at' => now()]);
        }
    }

    /**
     * Get product details by IDs
     */
    public function getProductDetails(array $productIds): array
    {
        if (!$this->adapter->isConnected()) {
            return [];
        }

        return $this->adapter->getApiClient()->getProductDetails($productIds);
    }
}
