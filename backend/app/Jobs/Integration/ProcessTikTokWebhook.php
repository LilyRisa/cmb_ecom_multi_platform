<?php

namespace App\Jobs\Integration;

use App\Models\Store;
use App\Models\Order;
use App\Models\Product;
use App\Models\StoreConnection;
use App\Models\TikTokShop;
use App\Services\Integration\TikTok\TikTokStoreAdapter;
use App\Services\Integration\TikTok\TikTokOrderSyncService;
use App\Services\Integration\TikTok\TikTokProductSyncService;
use App\Services\Integration\TikTok\TikTokOAuthService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use App\Traits\HasParserQueue;

class ProcessTikTokWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, HasParserQueue;

    public int $tries = 3;
    public int $backoff = 60;

    protected ?string $shopCipher;
    protected ?string $shopId;
    protected ?string $sellerId;
    protected array $payload;
    protected string $eventIdempotencyKey;

    /**
     * Create a new job instance.
     */
    public function __construct(?string $shopCipher, array $payload)
    {
        $this->shopCipher = $shopCipher;
        $this->payload = $payload;
        $this->onQueue('sync');

        $this->shopId = $payload['shop_id'] ?? ($payload['data']['shop_id'] ?? null);
        $this->sellerId = $payload['seller_id'] ?? ($payload['data']['seller_id'] ?? null);

        // Generate idempotency key from webhook data
        // Key format: tiktok_webhook:{shop_id}:{event_type}:{event_id or order_id}
        // This prevents duplicate processing when TikTok retries the webhook
        $eventType = $payload['event_type'] ?? 'unknown';
        $eventId = $payload['event_id'] ?? '';
        $orderId = $payload['data']['order_id'] ?? '';
        $dataHash = md5(json_encode($payload['data'] ?? []));
        $shopReference = $this->shopCipher
            ?? $this->shopId
            ?? $this->sellerId
            ?? 'unknown';

        $this->eventIdempotencyKey = "tiktok_webhook:{$shopReference}:{$eventType}:{$eventId}:{$orderId}:{$dataHash}";
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        // Idempotency check - prevent duplicate processing
        // Use Redis/Cache with 24-hour TTL to track processed webhooks
        $cacheKey = $this->eventIdempotencyKey;
        $lockTimeout = 300; // 5 minutes lock timeout

        $lock = Cache::lock($cacheKey . ':lock', $lockTimeout);

        if (!$lock->get()) {
            Log::info('TikTok webhook: Already being processed, skipping', [
                'key' => $cacheKey,
            ]);
            return;
        }

        try {
            // Check if this event was already processed
            if (Cache::has($cacheKey)) {
                Log::info('TikTok webhook: Already processed, skipping (idempotency)', [
                    'key' => $cacheKey,
                ]);
                return;
            }

            $eventType = $this->payload['event_type'] ?? 'unknown';
            $data = $this->payload['data'] ?? [];

            Log::info('Processing TikTok webhook', [
                'event_type' => $eventType,
                'shop_cipher' => $this->shopCipher,
                'idempotency_key' => $cacheKey,
            ]);

            if ($this->isAuthorizationEvent($eventType)) {
                $this->handleAuthorizationEvent();
                Cache::put($cacheKey, true, now()->addHours(24));
                return;
            }

            // Find the store
            $store = $this->findStore();

            if (!$store) {
                Log::warning('TikTok webhook: Store not found', [
                    'shop_cipher' => $this->shopCipher,
                ]);
                // Still mark as processed to prevent retries
                Cache::put($cacheKey, true, now()->addHours(24));
                return;
            }

            try {
                match ($eventType) {
                    // Order events
                    'order.created', 'order.paid' => $this->handleOrderCreated($store, $data),
                    'order.status_changed' => $this->handleOrderStatusChanged($store, $data),
                    'order.shipped' => $this->handleOrderShipped($store, $data),
                    'order.cancelled' => $this->handleOrderCancelled($store, $data),
                    'order.refund' => $this->handleOrderRefund($store, $data),

                    // Product events
                    'product.created' => $this->handleProductCreated($store, $data),
                    'product.updated' => $this->handleProductUpdated($store, $data),
                    'product.deleted' => $this->handleProductDeleted($store, $data),

                    // Default
                    default => Log::info("Unhandled TikTok webhook event: {$eventType}", [
                        'shop_id' => $this->shopCipher,
                        'data' => $data,
                    ])
                };

                // Mark as successfully processed
                Cache::put($cacheKey, true, now()->addHours(24));
            } catch (\Exception $e) {
                Log::error('TikTok webhook processing failed', [
                    'event_type' => $eventType,
                    'store_id' => $store->id,
                    'error' => $e->getMessage(),
                ]);

                throw $e;
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Find store by shop cipher
     */
    protected function findStore(): ?Store
    {
        // Try by shop cipher in connection metadata
        if ($this->shopCipher) {
            $store = Store::whereHas('storeConnections', function ($query) {
                $query->where('platform', 'tiktok')
                    ->where('metadata->shop_cipher', $this->shopCipher);
            })->first();

            if ($store) {
                return $store;
            }
        }

        // Try by shop_id stored directly on store or connection metadata
        if ($this->shopId) {
            $store = Store::where('shop_id', $this->shopId)->first();
            if ($store) {
                return $store;
            }

            $store = Store::whereHas('storeConnections', function ($query) {
                $query->where('platform', 'tiktok')
                    ->where('metadata->shop_id', $this->shopId);
            })->first();

            if ($store) {
                return $store;
            }
        }

        // Try by seller_id stored in connection metadata
        if ($this->sellerId) {
            $store = Store::whereHas('storeConnections', function ($query) {
                $query->where('platform', 'tiktok')
                    ->where('metadata->seller_id', $this->sellerId);
            })->first();

            if ($store) {
                return $store;
            }
        }

        return null;
    }

    protected function isAuthorizationEvent(string $eventType): bool
    {
        $normalized = strtolower($eventType);

        if (str_starts_with($normalized, 'authorization.')) {
            return true;
        }

        return in_array($normalized, [
            'shop.deauthorized',
            'shop.authorized',
            'oauth.authorization_code',
        ], true);
    }

    protected function handleAuthorizationEvent(): void
    {
        $eventType = strtolower($this->payload['event_type'] ?? 'unknown');
        $data = $this->payload['data'] ?? [];

        if (in_array($eventType, ['authorization.revoked', 'shop.deauthorized'], true)) {
            $this->revokeAuthorization($data);
            return;
        }

        $authCode = $data['auth_code'] ?? $this->payload['auth_code'] ?? null;
        $state = $data['state'] ?? $this->payload['state'] ?? null;

        if (!$authCode) {
            Log::info('TikTok webhook: Authorization event received without auth_code', [
                'event_type' => $eventType,
                'shop_id' => $this->shopId,
            ]);
            return;
        }

        $oauthService = new TikTokOAuthService();
        $tokens = $oauthService->exchangeCodeForTokens($authCode, $state);

        if (!$tokens) {
            Log::warning('TikTok webhook: Failed to exchange auth_code from webhook', [
                'event_type' => $eventType,
                'shop_id' => $this->shopId,
            ]);
            return;
        }

        $this->storeTokensFromWebhook($tokens, $data);
    }

    protected function revokeAuthorization(array $data): void
    {
        $reason = $data['reason'] ?? $this->payload['message'] ?? null;

        $identifiers = array_filter([
            'shop_cipher' => $this->shopCipher,
            'shop_id' => $this->shopId ?? ($data['shop_id'] ?? null),
            'seller_id' => $this->sellerId ?? ($data['seller_id'] ?? null),
        ]);

        if (empty($identifiers)) {
            Log::warning('TikTok webhook: Authorization revoke event missing identifiers');
            return;
        }

        $connections = StoreConnection::where('platform', 'tiktok')
            ->where(function ($query) use ($identifiers) {
                foreach ($identifiers as $key => $value) {
                    $column = match ($key) {
                        'shop_cipher' => 'metadata->shop_cipher',
                        'shop_id' => 'metadata->shop_id',
                        'seller_id' => 'metadata->seller_id',
                    };

                    $query->orWhere($column, $value);
                }
            })->get();

        foreach ($connections as $connection) {
            $metadata = $connection->metadata ?? [];
            $metadata['revoked_at'] = now()->toIso8601String();
            if ($reason) {
                $metadata['revoked_reason'] = $reason;
            }

            $connection->update([
                'status' => StoreConnection::STATUS_REVOKED,
                'metadata' => $metadata,
            ]);
        }

        $shops = TikTokShop::where(function ($query) use ($identifiers) {
            if (isset($identifiers['shop_id'])) {
                $query->orWhere('shop_id', $identifiers['shop_id']);
            }

            if (isset($identifiers['shop_cipher'])) {
                $query->orWhere('shop_cipher', $identifiers['shop_cipher']);
            }

            if (isset($identifiers['seller_id'])) {
                $query->orWhere('seller_id', $identifiers['seller_id']);
            }
        })->get();

        foreach ($shops as $shop) {
            $metadata = $shop->metadata ?? [];
            $metadata['revoked_at'] = now()->toIso8601String();
            if ($reason) {
                $metadata['revoked_reason'] = $reason;
            }

            $shop->update([
                'status' => TikTokShop::STATUS_REVOKED,
                'metadata' => $metadata,
            ]);
        }

        Log::info('TikTok webhook: Authorization revoked', [
            'shop_id' => $identifiers['shop_id'] ?? null,
            'shop_cipher' => $identifiers['shop_cipher'] ?? null,
            'seller_id' => $identifiers['seller_id'] ?? null,
            'connections_revoked' => $connections->count(),
            'shops_revoked' => $shops->count(),
        ]);
    }

    protected function storeTokensFromWebhook(array $tokens, array $data): void
    {
        $shopId = $tokens['shop_id'] ?? $this->shopId ?? ($data['shop_id'] ?? null);

        if (!$shopId) {
            Log::warning('TikTok webhook: Received tokens without shop_id', [
                'payload' => $this->payload,
            ]);
            return;
        }

        $this->shopCipher = $this->shopCipher ?: $shopId;

        $shop = TikTokShop::where('shop_id', $shopId)->first();

        if ($shop) {
            $shop->updateTokens([
                'access_token' => $tokens['access_token'],
                'refresh_token' => $tokens['refresh_token'] ?? $shop->refresh_token,
                'expires_in' => $tokens['expires_in'] ?? 0,
                'refresh_token_expires_in' => $tokens['refresh_token_expires_in'] ?? 0,
            ]);

            $metadata = $shop->metadata ?? [];
            $metadata['webhook_refreshed_at'] = now()->toIso8601String();

            $shop->update([
                'status' => TikTokShop::STATUS_ACTIVE,
                'shop_name' => $tokens['shop_name'] ?? $shop->shop_name,
                'seller_name' => $tokens['seller_name'] ?? $shop->seller_name,
                'seller_id' => $tokens['seller_id'] ?? $shop->seller_id,
                'shop_cipher' => $shopId,
                'metadata' => $metadata,
            ]);

            Log::info('TikTok webhook: Updated tokens for TikTok shop via webhook', [
                'shop_id' => $shopId,
            ]);
            return;
        }

        $connection = StoreConnection::where('platform', 'tiktok')
            ->where(function ($query) use ($shopId) {
                $query->orWhere('metadata->shop_id', $shopId)
                    ->orWhere('metadata->shop_cipher', $shopId);
            })->first();

        if ($connection) {
            $metadata = $connection->metadata ?? [];
            $metadata['shop_id'] = $metadata['shop_id'] ?? $shopId;
            $metadata['shop_name'] = $tokens['shop_name'] ?? $metadata['shop_name'] ?? null;
            $metadata['seller_id'] = $tokens['seller_id'] ?? $metadata['seller_id'] ?? null;
            $metadata['seller_name'] = $tokens['seller_name'] ?? $metadata['seller_name'] ?? null;
            $metadata['webhook_refreshed_at'] = now()->toIso8601String();

            $expiresAt = isset($tokens['expires_in'])
                ? now()->addSeconds((int) $tokens['expires_in'])
                : $connection->expires_at;

            $connection->update([
                'status' => StoreConnection::STATUS_ACTIVE,
                'access_token' => $tokens['access_token'],
                'refresh_token' => $tokens['refresh_token'] ?? $connection->refresh_token,
                'expires_at' => $expiresAt,
                'metadata' => $metadata,
            ]);

            Log::info('TikTok webhook: Updated store connection tokens via webhook', [
                'store_id' => $connection->store_id,
                'shop_id' => $shopId,
            ]);
            return;
        }

        Log::warning('TikTok webhook: Token payload received but no matching store found', [
            'shop_id' => $shopId,
        ]);
    }

    /**
     * Handle order created event
     *
     * IMPORTANT: Uses idempotency check at job level to prevent duplicates.
     * Additional check at database level uses unique constraint on (tenant_id, store_id, external_order_id)
     */
    protected function handleOrderCreated(Store $store, array $data): void
    {
        $orderId = $data['order_id'] ?? null;
        if (!$orderId) {
            Log::warning('TikTok webhook: No order_id in order.created event');
            return;
        }

        // Check if order already exists locally (idempotency at database level)
        // Uses index: idx_orders_external_order for fast lookup
        $existingOrder = Order::where('external_order_id', $orderId)
            ->where('store_id', $store->id)
            ->first();

        if ($existingOrder) {
            Log::info('TikTok webhook: Order already exists, skipping', [
                'order_id' => $orderId,
            ]);
            return;
        }

        // Fetch full order details and create
        $adapter = new TikTokStoreAdapter();
        $adapter->setStore($store);

        $orderSync = new TikTokOrderSyncService($adapter);
        $orderDetails = $orderSync->getOrderDetails([$orderId]);

        if (!empty($orderDetails)) {
            $orderSync->syncOrders();
        }
    }

    /**
     * Handle order status changed event
     */
    protected function handleOrderStatusChanged(Store $store, array $data): void
    {
        $orderId = $data['order_id'] ?? null;
        $newStatus = $data['order_status'] ?? null;

        if (!$orderId || !$newStatus) {
            Log::warning('TikTok webhook: Missing order_id or status in order.status_changed event');
            return;
        }

        $order = Order::where('external_order_id', $orderId)
            ->where('store_id', $store->id)
            ->first();

        if (!$order) {
            Log::warning('TikTok webhook: Order not found for status update', [
                'order_id' => $orderId,
            ]);
            return;
        }

        $statusMap = [
            'pending' => 'pending',
            'unpaid' => 'pending',
            'paid' => 'processing',
            'processing' => 'processing',
            'shipped' => 'shipped',
            'delivered' => 'delivered',
            'cancelled' => 'cancelled',
            'refunded' => 'refunded',
        ];

        $mappedStatus = $statusMap[strtolower($newStatus)] ?? 'pending';

        if ($order->status !== $mappedStatus) {
            $order->update(['status' => $mappedStatus]);

            Log::info('TikTok webhook: Order status updated', [
                'order_id' => $orderId,
                'old_status' => $order->getOriginal('status'),
                'new_status' => $mappedStatus,
            ]);
        }
    }

    /**
     * Handle order shipped event
     */
    protected function handleOrderShipped(Store $store, array $data): void
    {
        $orderId = $data['order_id'] ?? null;

        if (!$orderId) {
            return;
        }

        $order = Order::where('external_order_id', $orderId)
            ->where('store_id', $store->id)
            ->first();

        if ($order) {
            $order->update([
                'status' => 'shipped',
                'tracking_number' => $data['tracking_number'] ?? $order->tracking_number,
                'carrier' => $data['logistics_channel'] ?? $order->carrier,
                'shipped_at' => now(),
            ]);
        }
    }

    /**
     * Handle order cancelled event
     */
    protected function handleOrderCancelled(Store $store, array $data): void
    {
        $orderId = $data['order_id'] ?? null;
        $reason = $data['cancel_reason'] ?? 'Cancelled by TikTok';

        if (!$orderId) {
            return;
        }

        $order = Order::where('external_order_id', $orderId)
            ->where('store_id', $store->id)
            ->first();

        if ($order) {
            $order->update([
                'status' => 'cancelled',
                'cancel_reason' => $reason,
                'cancelled_at' => now(),
            ]);
        }
    }

    /**
     * Handle order refund event
     */
    protected function handleOrderRefund(Store $store, array $data): void
    {
        $orderId = $data['order_id'] ?? null;
        $refundAmount = $data['refund_amount'] ?? 0;

        if (!$orderId) {
            return;
        }

        $order = Order::where('external_order_id', $orderId)
            ->where('store_id', $store->id)
            ->first();

        if ($order) {
            $order->update([
                'status' => 'refunded',
                'refund_amount' => $refundAmount,
                'refunded_at' => now(),
            ]);
        }
    }

    /**
     * Handle product created event
     */
    protected function handleProductCreated(Store $store, array $data): void
    {
        $productId = $data['product_id'] ?? null;

        if (!$productId) {
            return;
        }

        $existingProduct = Product::where('external_id', $productId)
            ->where('store_id', $store->id)
            ->first();

        if ($existingProduct) {
            return;
        }

        $adapter = new TikTokStoreAdapter();
        $adapter->setStore($store);

        $productSync = new TikTokProductSyncService($adapter);
        $productDetails = $productSync->getProductDetails([$productId]);

        if (!empty($productDetails)) {
            $productSync->syncProducts();
        }
    }

    /**
     * Handle product updated event
     */
    protected function handleProductUpdated(Store $store, array $data): void
    {
        $productId = $data['product_id'] ?? null;

        if (!$productId) {
            return;
        }

        $product = Product::where('external_id', $productId)
            ->where('store_id', $store->id)
            ->first();

        if (!$product) {
            // Product not synced yet, trigger sync
            $this->handleProductCreated($store, $data);
            return;
        }

        $adapter = new TikTokStoreAdapter();
        $adapter->setStore($store);

        $productSync = new TikTokProductSyncService($adapter);
        $productSync->syncProducts();
    }

    /**
     * Handle product deleted event
     */
    protected function handleProductDeleted(Store $store, array $data): void
    {
        $productId = $data['product_id'] ?? null;

        if (!$productId) {
            return;
        }

        $product = Product::where('external_id', $productId)
            ->where('store_id', $store->id)
            ->first();

        if ($product) {
            $product->update(['status' => 'deleted']);
        }
    }

    /**
     * Handle job failure
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('TikTok webhook job failed permanently', [
            'event_type' => $this->payload['event_type'] ?? 'unknown',
            'shop_cipher' => $this->shopCipher,
            'idempotency_key' => $this->eventIdempotencyKey,
            'error' => $exception->getMessage(),
        ]);
    }
}
