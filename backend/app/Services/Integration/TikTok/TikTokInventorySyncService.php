<?php

namespace App\Services\Integration\TikTok;

use App\Models\Store;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StoreConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class TikTokInventorySyncService
{
    private TikTokStoreAdapter $adapter;
    private int $batchSize;

    public function __construct(?TikTokStoreAdapter $adapter = null)
    {
        $this->adapter = $adapter ?? new TikTokStoreAdapter();
        $this->batchSize = config('tiktok.sync.inventory_batch_size', 100);
    }

    /**
     * Set store to sync inventory for
     */
    public function setStore(Store $store): self
    {
        $this->adapter->setStore($store);
        return $this;
    }

    /**
     * Push local inventory to TikTok
     */
    public function syncInventoryToTikTok(?int $warehouseId = null): array
    {
        if (!$this->adapter->isConnected()) {
            return [
                'success' => false,
                'error' => 'Store not connected to TikTok',
                'synced' => 0,
                'failed' => 0,
            ];
        }

        // Check and refresh token if needed
        if ($this->adapter->needsTokenRefresh()) {
            $this->adapter->refreshToken();
        }

        $results = [
            'success' => true,
            'synced' => 0,
            'failed' => 0,
            'errors' => [],
        ];

        try {
            $inventoryItems = $this->getLocalInventory($warehouseId);
            $batches = array_chunk($inventoryItems, $this->batchSize);

            foreach ($batches as $batch) {
                try {
                    $this->pushInventoryBatch($batch);
                    $results['synced'] += count($batch);
                } catch (\Exception $e) {
                    $results['failed'] += count($batch);
                    $results['errors'][] = [
                        'batch_size' => count($batch),
                        'error' => $e->getMessage(),
                    ];
                    Log::error('TikTok inventory push batch failed', [
                        'batch_size' => count($batch),
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            // Update last sync time
            $this->updateLastSyncTime();
        } catch (\Exception $e) {
            $results['success'] = false;
            $results['error'] = $e->getMessage();
            Log::error('TikTok inventory sync failed', [
                'store_id' => $this->adapter->getConnection()?->store_id,
                'error' => $e->getMessage(),
            ]);
        }

        return $results;
    }

    /**
     * Get local inventory for pushing to TikTok
     */
    protected function getLocalInventory(?int $warehouseId): array
    {
        $storeId = $this->adapter->getConnection()?->store_id;
        $store = Store::find($storeId);

        if (!$store) {
            return [];
        }

        $query = Product::where('store_id', $storeId)
            ->where('external_platform', 'tiktok')
            ->where('status', 'active')
            ->with(['variants' => function ($q) {
                $q->where('status', 'active');
            }]);

        $products = $query->get();
        $items = [];

        foreach ($products as $product) {
            if ($product->variants->isEmpty()) {
                // Product-level inventory
                $inventory = Inventory::where('product_id', $product->id)
                    ->where('warehouse_id', $warehouseId ?? $store->default_warehouse_id)
                    ->first();

                if ($inventory) {
                    $items[] = [
                        'sku_id' => $product->external_id,
                        'stock' => $inventory->quantity,
                        'warehouse_id' => $inventory->warehouse_id,
                    ];
                }
            } else {
                // Variant-level inventory
                foreach ($product->variants as $variant) {
                    $inventory = Inventory::where('product_id', $product->id)
                        ->where('variant_id', $variant->id)
                        ->where('warehouse_id', $warehouseId ?? $store->default_warehouse_id)
                        ->first();

                    $items[] = [
                        'sku_id' => $variant->external_id ?? $variant->sku,
                        'stock' => $inventory?->quantity ?? 0,
                        'warehouse_id' => $warehouseId ?? $store->default_warehouse_id,
                    ];
                }
            }
        }

        return $items;
    }

    /**
     * Push inventory batch to TikTok
     */
    protected function pushInventoryBatch(array $items): void
    {
        $inventoryItems = array_map(function ($item) {
            return [
                'sku_id' => $item['sku_id'],
                'stock_number' => max(0, (int) $item['stock']),
            ];
        }, $items);

        $success = $this->adapter->getApiClient()->updateInventory($inventoryItems);

        if (!$success) {
            throw new \Exception('Failed to update inventory on TikTok');
        }
    }

    /**
     * Decrease inventory when order is placed
     */
    public function decreaseInventory(array $orderItems): bool
    {
        if (!$this->adapter->isConnected()) {
            return false;
        }

        if ($this->adapter->needsTokenRefresh()) {
            $this->adapter->refreshToken();
        }

        try {
            $inventoryItems = [];

            foreach ($orderItems as $item) {
                $quantity = $item['quantity'] ?? 1;
                $sku = $item['sku'] ?? $item['external_item_id'] ?? null;

                if (!$sku) {
                    continue;
                }

                $inventoryItems[] = [
                    'sku_id' => $sku,
                    'stock_number' => max(0, $quantity),
                ];
            }

            if (empty($inventoryItems)) {
                return true;
            }

            return $this->adapter->getApiClient()->decreaseInventory($inventoryItems);
        } catch (\Exception $e) {
            Log::error('TikTok inventory decrease failed', [
                'order_items' => $orderItems,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Get inventory from TikTok
     */
    public function getTikTokInventory(): array
    {
        if (!$this->adapter->isConnected()) {
            return [];
        }

        if ($this->adapter->needsTokenRefresh()) {
            $this->adapter->refreshToken();
        }

        try {
            $inventory = [];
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

                foreach ($products as $product) {
                    foreach ($product['skus'] ?? [] as $sku) {
                        $inventory[] = [
                            'product_id' => $product['product_id'],
                            'sku_id' => $sku['sku_id'],
                            'stock' => $sku['stock'] ?? 0,
                            'reserved_stock' => $sku['reserved_stock'] ?? 0,
                            'available_stock' => $sku['available_stock'] ?? 0,
                        ];
                    }
                }

                $pageToken = $response['next_page_token'] ?? null;

            } while ($pageToken);

            return $inventory;
        } catch (\Exception $e) {
            Log::error('TikTok inventory fetch failed', [
                'error' => $e->getMessage(),
            ]);
            return [];
        }
    }

    /**
     * Update last sync time
     */
    protected function updateLastSyncTime(): void
    {
        $connection = $this->adapter->getConnection();
        if ($connection) {
            $connection->update(['last_inventory_sync_at' => now()]);
        }
    }

    /**
     * Check for low stock items
     */
    public function getLowStockItems(int $threshold = 10): array
    {
        $storeId = $this->adapter->getConnection()?->store_id;
        $store = Store::find($storeId);

        if (!$store) {
            return [];
        }

        $lowStockItems = [];

        $products = Product::where('store_id', $storeId)
            ->where('external_platform', 'tiktok')
            ->where('status', 'active')
            ->with(['variants'])
            ->get();

        foreach ($products as $product) {
            if ($product->variants->isEmpty()) {
                $inventory = Inventory::where('product_id', $product->id)
                    ->where('warehouse_id', $store->default_warehouse_id)
                    ->first();

                if ($inventory && $inventory->quantity <= $threshold) {
                    $lowStockItems[] = [
                        'product_id' => $product->id,
                        'external_id' => $product->external_id,
                        'name' => $product->name,
                        'current_stock' => $inventory->quantity,
                        'threshold' => $threshold,
                    ];
                }
            } else {
                foreach ($product->variants as $variant) {
                    if ($variant->status !== 'active') {
                        continue;
                    }

                    $inventory = Inventory::where('product_id', $product->id)
                        ->where('variant_id', $variant->id)
                        ->where('warehouse_id', $store->default_warehouse_id)
                        ->first();

                    if ($inventory && $inventory->quantity <= $threshold) {
                        $lowStockItems[] = [
                            'product_id' => $product->id,
                            'variant_id' => $variant->id,
                            'external_id' => $variant->external_id ?? $variant->sku,
                            'name' => $product->name,
                            'variant_name' => $variant->name,
                            'current_stock' => $inventory->quantity,
                            'threshold' => $threshold,
                        ];
                    }
                }
            }
        }

        return $lowStockItems;
    }
}
