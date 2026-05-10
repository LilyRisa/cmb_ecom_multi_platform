<?php

namespace App\Services\Integration;

use App\Models\Store;
use App\Models\StoreConnection;

interface StoreAdapterInterface
{
    /**
     * Set the store to work with
     */
    public function setStore(Store $store): self;

    /**
     * Check if store is connected
     */
    public function isConnected(): bool;

    /**
     * Check if token needs refresh
     */
    public function needsTokenRefresh(): bool;

    /**
     * Refresh access token
     */
    public function refreshToken(): bool;

    /**
     * Get shop information from the platform
     */
    public function getShopInfo(): ?array;

    /**
     * Test connection
     */
    public function testConnection(): bool;

    /**
     * Disconnect store from platform
     */
    public function disconnect(): bool;

    /**
     * Get sync capabilities
     */
    public function getCapabilities(): array;

    /**
     * Get platform identifier
     */
    public function getPlatform(): string;

    /**
     * Get sync status
     */
    public function getSyncStatus(): array;
}
