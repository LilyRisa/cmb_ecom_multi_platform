<?php

namespace App\Http\Controllers\Api\Integration;

use App\Http\Controllers\Controller;
use App\Services\Integration\TikTok\TikTokOAuthService;
use App\Services\Integration\TikTok\TikTokStoreAdapter;
use App\Services\Integration\TikTok\TikTokOrderSyncService;
use App\Services\Integration\TikTok\TikTokProductSyncService;
use App\Services\Integration\TikTok\TikTokInventorySyncService;
use App\Jobs\Integration\SyncTikTokOrders;
use App\Jobs\Integration\SyncTikTokProducts;
use App\Jobs\Integration\SyncTikTokInventory;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TikTokController extends Controller
{
    protected TikTokOAuthService $oauthService;

    public function __construct()
    {
        $this->oauthService = new TikTokOAuthService();
    }

    /**
     * Get OAuth authorization URL
     */
    public function auth(Request $request): JsonResponse
    {
        $request->validate([
            'store_id' => 'nullable|integer|exists:stores,id',
        ]);

        $storeId = $request->input('store_id');

        if ($storeId) {
            $store = Store::find($storeId);
            if (!$store) {
                return response()->json([
                    'success' => false,
                    'message' => 'Store not found',
                ], 404);
            }
        }

        // Check if credentials are configured
        if (!$this->oauthService->validateCredentials()) {
            $validationErrors = $this->oauthService->getValidationErrors();
            $message = 'TikTok API credentials not configured properly. Please check .env:' . "\n";
            foreach ($validationErrors as $err) {
                $message .= "- {$err}\n";
            }
            return response()->json([
                'success' => false,
                'message' => $message,
            ], 500);
        }

        $state = Str::random(32);
        $authUrl = $this->oauthService->getAuthorizationUrl($state, $storeId);

        // Store state in session/cache
        cache()->put("tiktok_oauth_state:{$state}", [
            'store_id' => $storeId,
            'created_at' => now()->timestamp,
        ], now()->addMinutes(10));

        return response()->json([
            'success' => true,
            'data' => [
                'auth_url' => $authUrl,
                'state' => $state,
            ],
        ]);
    }

    /**
     * Handle OAuth callback
     */
    public function callback(Request $request): JsonResponse
    {
        $request->validate([
            'code' => 'required|string',
            'state' => 'nullable|string',
        ]);

        $code = $request->input('code');
        $state = $request->input('state');

        // Verify state
        $stateData = cache()->pull("tiktok_oauth_state:{$state}");
        if (!$stateData) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired state',
            ], 400);
        }

        $storeId = $stateData['store_id'] ?? null;

        // Exchange code for tokens
        $tokens = $this->oauthService->exchangeCodeForTokens($code, $state);

        if (!$tokens) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to exchange authorization code',
            ], 500);
        }

        // Get shop cipher
        $shopCipher = $tokens['shop_id'] ?? null;

        if ($storeId) {
            // Connect to existing store
            $store = Store::find($storeId);
            if (!$store) {
                return response()->json([
                    'success' => false,
                    'message' => 'Store not found',
                ], 404);
            }

            $connection = $this->oauthService->createConnection($store, $tokens, null, $shopCipher);

            return response()->json([
                'success' => true,
                'data' => [
                    'connection_id' => $connection->id,
                    'shop_name' => $tokens['shop_name'] ?? null,
                    'seller_name' => $tokens['seller_name'] ?? null,
                ],
            ]);
        }

        // Return tokens for creating new store
        return response()->json([
            'success' => true,
            'data' => [
                'shop_name' => $tokens['shop_name'] ?? null,
                'seller_name' => $tokens['seller_name'] ?? null,
                'seller_id' => $tokens['seller_id'] ?? null,
                'shop_id' => $tokens['shop_id'] ?? null,
            ],
        ]);
    }

    /**
     * Get sync status
     */
    public function syncStatus(Request $request, int $storeId): JsonResponse
    {
        $store = Store::find($storeId);

        if (!$store) {
            return response()->json([
                'success' => false,
                'message' => 'Store not found',
            ], 404);
        }

        $adapter = new TikTokStoreAdapter();
        $adapter->setStore($store);

        return response()->json([
            'success' => true,
            'data' => $adapter->getSyncStatus(),
        ]);
    }

    /**
     * Trigger manual sync
     */
    public function sync(Request $request, int $storeId): JsonResponse
    {
        $request->validate([
            'type' => 'required|in:orders,products,inventory,all',
        ]);

        $store = Store::find($storeId);

        if (!$store) {
            return response()->json([
                'success' => false,
                'message' => 'Store not found',
            ], 404);
        }

        $adapter = new TikTokStoreAdapter();
        $adapter->setStore($store);

        if (!$adapter->isConnected()) {
            return response()->json([
                'success' => false,
                'message' => 'Store not connected to TikTok',
            ], 400);
        }

        $type = $request->input('type');

        // Dispatch sync jobs
        if ($type === 'orders' || $type === 'all') {
            SyncTikTokOrders::dispatch($store->id);
        }

        if ($type === 'products' || $type === 'all') {
            SyncTikTokProducts::dispatch($store->id);
        }

        if ($type === 'inventory' || $type === 'all') {
            SyncTikTokInventory::dispatch($store->id);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'dispatched' => true,
            ],
        ]);
    }

    /**
     * Test connection
     */
    public function testConnection(Request $request, int $storeId): JsonResponse
    {
        $store = Store::find($storeId);

        if (!$store) {
            return response()->json([
                'success' => false,
                'message' => 'Store not found',
            ], 404);
        }

        $adapter = new TikTokStoreAdapter();
        $adapter->setStore($store);

        if (!$adapter->isConnected()) {
            return response()->json([
                'success' => false,
                'message' => 'Store not connected to TikTok',
                'data' => [
                    'connected' => false,
                ],
            ]);
        }

        $testResult = $adapter->testConnection();

        return response()->json([
            'success' => true,
            'data' => [
                'connected' => true,
                'connection_test' => $testResult,
                'capabilities' => $adapter->getCapabilities(),
            ],
        ]);
    }

    /**
     * Disconnect TikTok
     */
    public function disconnect(int $storeId): JsonResponse
    {
        $store = Store::find($storeId);

        if (!$store) {
            return response()->json([
                'success' => false,
                'message' => 'Store not found',
            ], 404);
        }

        $adapter = new TikTokStoreAdapter();
        $adapter->setStore($store);

        $adapter->disconnect();

        return response()->json([
            'success' => true,
        ]);
    }

    /**
     * Refresh token
     */
    public function refreshToken(int $storeId): JsonResponse
    {
        $store = Store::find($storeId);

        if (!$store) {
            return response()->json([
                'success' => false,
                'message' => 'Store not found',
            ], 404);
        }

        $adapter = new TikTokStoreAdapter();
        $adapter->setStore($store);

        if (!$adapter->isConnected()) {
            return response()->json([
                'success' => false,
                'message' => 'Store not connected to TikTok',
            ], 400);
        }

        $result = $adapter->refreshToken();

        return response()->json([
            'success' => $result,
            'data' => [
                'refreshed' => $result,
            ],
        ]);
    }

    /**
     * Get available shops for the account
     */
    public function getShops(Request $request, int $storeId): JsonResponse
    {
        $store = Store::find($storeId);

        if (!$store) {
            return response()->json([
                'success' => false,
                'message' => 'Store not found',
            ], 404);
        }

        $adapter = new TikTokStoreAdapter();
        $adapter->setStore($store);

        if (!$adapter->isConnected()) {
            return response()->json([
                'success' => false,
                'message' => 'Store not connected to TikTok',
            ], 400);
        }

        $shops = $adapter->getActiveShops();

        return response()->json([
            'success' => true,
            'data' => $shops,
        ]);
    }
}
