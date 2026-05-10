<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\Integration\TikTok\TikTokOAuthService;
use App\Services\Integration\TikTok\TikTokStoreAdapter;
use App\Jobs\Integration\SyncTikTokOrders;
use App\Jobs\Integration\SyncTikTokProducts;
use App\Jobs\Integration\SyncTikTokInventory;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;

class StoreController extends Controller
{
    /**
     * List all stores for the current tenant
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $tenantId = $user->tenant_id ?? 1;

            $stores = [];
            try {
                $stores = Store::where('tenant_id', $tenantId)
                    ->with(['connection' => function ($q) {
                        $q->where('status', 'active');
                    }])
                    ->orderBy('created_at', 'desc')
                    ->get()
                    ->map(function ($store) {
                        return $this->formatStore($store);
                    })->toArray();
            } catch (\Throwable $e) {
                \Log::warning('StoreController::index: DB error', ['error' => $e->getMessage()]);
                $stores = [];
            }

            return response()->json([
                'success' => true,
                'data' => $stores,
            ]);
        } catch (\Throwable $e) {
            \Log::error('StoreController::index error', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to load stores',
                'data' => [],
            ], 200);
        }
    }

    /**
     * Create a new store
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'platform' => ['required', 'string', 'in:tiktok,shopee,lazada,manual'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = $request->user();
        $tenantId = $user->tenant_id ?? 1;

        $store = Store::create([
            'tenant_id' => $tenantId,
            'name' => $request->name,
            'platform' => $request->platform,
            'code' => Str::slug($request->name) . '-' . Str::random(4),
            'status' => 'active',
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->formatStore($store->load(['connection' => function ($q) {
                $q->where('status', 'active');
            }])),
        ], 201);
    }

    /**
     * Get store details
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $tenantId = $user->tenant_id ?? 1;

        $store = Store::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->with(['connection' => function ($q) {
                $q->where('status', 'active');
            }])
            ->first();

        if (!$store) {
            return response()->json([
                'success' => false,
                'message' => 'Store not found',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $this->formatStore($store),
        ]);
    }

    /**
     * Update store
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $tenantId = $user->tenant_id ?? 1;

        $store = Store::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->first();

        if (!$store) {
            return response()->json([
                'success' => false,
                'message' => 'Store not found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'name' => ['sometimes', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $store->update($request->only(['name', 'is_active']));

        return response()->json([
            'success' => true,
            'data' => $this->formatStore($store->fresh()),
        ]);
    }

    /**
     * Delete store
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $tenantId = $user->tenant_id ?? 1;

        $store = Store::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->first();

        if (!$store) {
            return response()->json([
                'success' => false,
                'message' => 'Store not found',
            ], 404);
        }

        // Disconnect first
        $adapter = new TikTokStoreAdapter();
        $adapter->setStore($store);
        if ($store->platform === 'tiktok') {
            $adapter->disconnect();
        }

        $store->delete();

        return response()->json([
            'success' => true,
        ]);
    }

    /**
     * Connect store to platform (get OAuth URL)
     */
    public function connect(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();
            $tenantId = $user->tenant_id ?? 1;

            $store = Store::where('id', $id)
                ->where('tenant_id', $tenantId)
                ->first();

            if (!$store) {
                return response()->json([
                    'success' => false,
                    'message' => 'Store not found',
                ], 404);
            }

            if ($store->platform !== 'tiktok') {
                return response()->json([
                    'success' => false,
                    'message' => 'Only TikTok stores support OAuth connection',
                ], 400);
            }

            $oauthService = new TikTokOAuthService();

            if (!$oauthService->validateCredentials()) {
                $validationErrors = $oauthService->getValidationErrors();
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
            $authUrl = $oauthService->getAuthorizationUrl($state, $store->id);

            cache()->put("tiktok_oauth_state:{$state}", [
                'store_id' => $store->id,
                'tenant_id' => $tenantId,
                'created_at' => now()->timestamp,
            ], now()->addMinutes(10));

            return response()->json([
                'success' => true,
                'data' => [
                    'auth_url' => $authUrl,
                    'state' => $state,
                ],
            ]);
        } catch (\Throwable $e) {
            \Log::error('StoreController::connect error', ['error' => $e->getMessage(), 'store_id' => $id]);
            return response()->json([
                'success' => false,
                'message' => 'Connection failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Disconnect store from platform
     */
    public function disconnect(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $tenantId = $user->tenant_id ?? 1;

        $store = Store::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->first();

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
     * Sync store data (orders, products, inventory)
     */
    public function sync(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'type' => ['required', 'in:orders,products,inventory,all'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $user = $request->user();
            $tenantId = $user->tenant_id ?? 1;

            $store = Store::where('id', $id)
                ->where('tenant_id', $tenantId)
                ->first();

            if (!$store) {
                return response()->json([
                    'success' => false,
                    'message' => 'Store not found',
                ], 404);
            }

            if ($store->platform === 'tiktok' && !$this->isStoreConnected($store)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Store is not connected to TikTok. Please connect first.',
                ], 400);
            }

            $type = $request->input('type');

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
                    'type' => $type,
                ],
            ]);
        } catch (\Throwable $e) {
            \Log::error('StoreController::sync error', ['error' => $e->getMessage(), 'store_id' => $id]);
            return response()->json([
                'success' => false,
                'message' => 'Sync failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    protected function isStoreConnected(Store $store): bool
    {
        try {
            return $store->connection()->where('status', 'active')->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Format store for response
     */
    protected function formatStore(Store $store): array
    {
        /** @var \App\Models\StoreConnection|null $connection */
        $connection = $store->connection()->first();
        $isConnected = $connection && $connection->status === 'active';

        // Get order count and revenue from orders relationship
        $orderStats = $store->orders()
            ->selectRaw('COUNT(*) as total_orders, COALESCE(SUM(total_amount), 0) as total_revenue')
            ->first();

        return [
            'id' => $store->id,
            'name' => $store->name,
            'platform' => $store->platform,
            'status' => $isConnected ? 'connected' : 'disconnected',
            'is_active' => $store->is_active ?? true,
            'is_connected' => $isConnected,
            'last_sync_at' => $store->last_sync_at?->toIso8601String(),
            'orders_count' => (int) ($orderStats->total_orders ?? 0),
            'revenue' => (float) ($orderStats->total_revenue ?? 0),
            'connection' => $connection ? [
                'id' => $connection->id,
                'status' => $connection->status,
                'shop_name' => $connection->shop_name ?? null,
                'connected_at' => isset($connection->connected_at) ? $connection->connected_at?->toIso8601String() : $connection->created_at?->toIso8601String(),
            ] : null,
            'created_at' => $store->created_at?->toIso8601String(),
            'updated_at' => $store->updated_at?->toIso8601String(),
        ];
    }
}
