<?php

namespace App\Services\Integration\TikTok;

use App\Models\Store;
use App\Models\StoreConnection;
use App\Services\Integration\StoreAdapterInterface;
use Illuminate\Support\Facades\Log;

class TikTokStoreAdapter implements StoreAdapterInterface
{
    private TikTokApiClient $apiClient;
    private ?Store $store = null;
    private ?StoreConnection $connection = null;

    public function __construct(?TikTokApiClient $apiClient = null)
    {
        $this->apiClient = $apiClient ?? new TikTokApiClient(
            config('tiktok.app_key'),
            config('tiktok.app_secret')
        );
    }

    /**
     * Set the store to work with
     */
    public function setStore(Store $store): self
    {
        $this->store = $store;
        $this->loadConnection();
        return $this;
    }

    /**
     * Load active connection for the store
     */
    protected function loadConnection(): void
    {
        if (!$this->store) {
            return;
        }

        $this->connection = $this->store->storeConnections()
            ->where('platform', 'tiktok')
            ->where('status', 'active')
            ->first();

        if ($this->connection) {
            $this->apiClient->setAccessToken($this->connection->access_token);

            $metadata = $this->connection->metadata ?? [];
            if (!empty($metadata['shop_id'])) {
                $this->apiClient->setShopCipher($metadata['shop_id']);
            }
        }
    }

    /**
     * Get the API client
     */
    public function getApiClient(): TikTokApiClient
    {
        return $this->apiClient;
    }

    /**
     * Get the active connection
     */
    public function getConnection(): ?StoreConnection
    {
        return $this->connection;
    }

    /**
     * Check if store is connected
     */
    public function isConnected(): bool
    {
        return $this->connection !== null && !empty($this->connection->access_token);
    }

    /**
     * Check if token needs refresh
     */
    public function needsTokenRefresh(): bool
    {
        if (!$this->connection || !$this->connection->expires_at) {
            return false;
        }

        // Refresh if token expires in less than 5 minutes
        return $this->connection->expires_at->diffInMinutes(now()) < 5;
    }

    /**
     * Refresh access token
     */
    public function refreshToken(): bool
    {
        if (!$this->connection || !$this->connection->refresh_token) {
            return false;
        }

        $oauthService = new TikTokOAuthService();
        $tokens = $oauthService->refreshAccessToken($this->connection->refresh_token);

        if ($tokens) {
            $this->connection->update([
                'access_token' => $tokens['access_token'],
                'refresh_token' => $tokens['refresh_token'] ?? $this->connection->refresh_token,
                'expires_at' => now()->addSeconds($tokens['expires_in']),
            ]);

            $this->apiClient->setAccessToken($tokens['access_token']);
            return true;
        }

        return false;
    }

    /**
     * Get shop information from TikTok
     */
    public function getShopInfo(): ?array
    {
        if (!$this->isConnected()) {
            return null;
        }

        return $this->apiClient->getShopInfo();
    }

    /**
     * Get active shops
     */
    public function getActiveShops(): array
    {
        if (!$this->isConnected()) {
            return [];
        }

        return $this->apiClient->getActiveShops();
    }

    /**
     * Test connection
     */
    public function testConnection(): bool
    {
        if (!$this->isConnected()) {
            return false;
        }

        try {
            // Try to get shop info as a connection test
            $shops = $this->getActiveShops();
            return !empty($shops);
        } catch (\Exception $e) {
            Log::error('TikTok connection test failed', [
                'store_id' => $this->store?->id,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Disconnect store from TikTok
     */
    public function disconnect(): bool
    {
        if (!$this->connection) {
            return true;
        }

        try {
            $oauthService = new TikTokOAuthService();
            $oauthService->revokeToken($this->connection->access_token);
        } catch (\Exception $e) {
            Log::warning('TikTok token revoke failed during disconnect', [
                'store_id' => $this->store?->id,
                'error' => $e->getMessage(),
            ]);
        }

        $this->connection->update(['status' => 'disconnected']);
        $this->connection = null;

        return true;
    }

    /**
     * Get sync capabilities
     */
    public function getCapabilities(): array
    {
        return [
            'orders' => [
                'list' => true,
                'detail' => true,
                'status_update' => true,
                'cancel' => false,
            ],
            'products' => [
                'list' => true,
                'detail' => true,
                'create' => false,
                'update' => false,
                'delete' => false,
            ],
            'inventory' => [
                'get' => true,
                'update' => true,
                'decrease' => true,
            ],
            'fulfillment' => [
                'ship' => true,
                'tracking' => true,
            ],
            'returns' => [
                'list' => true,
                'detail' => true,
                'handle' => false,
            ],
        ];
    }

    /**
     * Get platform identifier
     */
    public function getPlatform(): string
    {
        return 'tiktok';
    }

    /**
     * Get sync status
     */
    public function getSyncStatus(): array
    {
        return [
            'connected' => $this->isConnected(),
            'token_valid' => $this->connection?->expires_at?->isFuture() ?? false,
            'needs_refresh' => $this->needsTokenRefresh(),
            'last_sync' => $this->connection?->last_sync_at?->toIso8601String(),
            'capabilities' => $this->getCapabilities(),
        ];
    }
}
