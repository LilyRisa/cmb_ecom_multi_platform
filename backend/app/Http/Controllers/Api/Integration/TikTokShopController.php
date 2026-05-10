<?php

namespace App\Http\Controllers\Api\Integration;

use App\Http\Controllers\Controller;
use App\Http\Requests\TikTok\TikTokConnectRequest;
use App\Http\Requests\TikTok\TikTokCallbackRequest;
use App\Http\Resources\TikTokShopResource;
use App\Models\TikTokShop;
use App\Services\Integration\TikTok\TikTokShopService;
use App\Services\Integration\TikTok\TikTokApiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * TikTok Shop OAuth Controller
 * 
 * Handles OAuth flow for TikTok Shop integration:
 * - GET /api/v1/tiktok/connect - Generate authorization URL
 * - GET /api/v1/tiktok/callback - Handle OAuth callback
 */
class TikTokShopController extends Controller
{
    public function __construct(
        protected TikTokShopService $shopService
    ) {}

    /**
     * Step 1: Generate authorization URL
     * 
     * @api {GET} /api/v1/tiktok/connect
     * @apiName GetAuthorizationUrl
     * @apiGroup TikTok OAuth
     * @apiDescription Generate TikTok OAuth authorization URL for user to authorize
     * 
     * @apiQuery {Integer} [store_id] Optional store ID to associate with the connection
     * 
     * @apiSuccess {Boolean} success
     * @apiSuccess {Object} data
     * @apiSuccess {String} data.auth_url TikTok authorization URL
     * @apiSuccess {String} data.state OAuth state for CSRF protection
     * @apiSuccess {Integer} data.expires_in URL expiration time in seconds
     */
    public function connect(TikTokConnectRequest $request): JsonResponse
    {
        try {
            // Check if credentials are configured
            if (!$this->shopService->isConfigured()) {
                $errors = $this->shopService->getConfigErrors();
                return response()->json([
                    'success' => false,
                    'message' => 'TikTok API credentials not configured',
                    'errors' => $errors,
                ], 500);
            }

            // Get tenant ID from authenticated user or request
            $tenantId = $this->getTenantId($request);
            $storeId = $request->input('store_id');

            // Generate authorization URL
            $authUrlDTO = $this->shopService->generateAuthUrl($tenantId, $storeId);

            Log::info('TikTok OAuth: Generated connect URL', [
                'tenant_id' => $tenantId,
                'store_id' => $storeId,
                'state' => substr($authUrlDTO->state, 0, 8) . '...',
            ]);

            return response()->json([
                'success' => true,
                'data' => [
                    'auth_url' => $authUrlDTO->auth_url,
                    'state' => $authUrlDTO->state,
                    'expires_in' => $authUrlDTO->expires_in,
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('TikTok OAuth: Failed to generate auth URL', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to generate authorization URL: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Step 2: Handle OAuth callback
     * 
     * @api {GET} /api/v1/tiktok/callback
     * @apiName OAuthCallback
     * @apiGroup TikTok OAuth
     * @apiDescription Handle callback from TikTok after user authorizes
     * 
     * @apiQuery {String} code Authorization code from TikTok
     * @apiQuery {String} state OAuth state parameter
     * 
     * @apiSuccess {Boolean} success
     * @apiSuccess {Object} data
     * @apiSuccess {String} data.shop_id TikTok Shop ID
     * @apiSuccess {String} data.shop_name TikTok Shop name
     * @apiSuccess {String} data.seller_id Seller ID
     * @apiSuccess {String} data.seller_name Seller name
     * 
     * @apiError {Boolean} success false
     * @apiError {String} message Error message
     */
    public function callback(TikTokCallbackRequest $request): JsonResponse
    {
        $code = $request->input('code');
        $state = $request->input('state');

        Log::info('TikTok OAuth: Callback received', [
            'state' => substr($state, 0, 8) . '...',
        ]);

        $result = $this->shopService->handleCallback($code, $state);

        if (!$result->success) {
            return response()->json([
                'success' => false,
                'message' => $result->message,
            ], 400);
        }

        return response()->json([
            'success' => true,
            'data' => $result->toArray(),
        ]);
    }

    /**
     * Get list of connected TikTok shops
     * 
     * @api {GET} /api/v1/tiktok/shops
     * @apiName GetTikTokShops
     * @apiGroup TikTok OAuth
     */
    public function index(Request $request): JsonResponse
    {
        $tenantId = $this->getTenantId($request);

        $shops = TikTokShop::where('tenant_id', $tenantId)
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => TikTokShopResource::collection($shops),
        ]);
    }

    /**
     * Get a specific TikTok shop
     * 
     * @api {GET} /api/v1/tiktok/shops/{id}
     * @apiName GetTikTokShop
     * @apiGroup TikTok OAuth
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->getTenantId($request);

        $shop = TikTokShop::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->first();

        if (!$shop) {
            return response()->json([
                'success' => false,
                'message' => 'TikTok Shop not found',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => new TikTokShopResource($shop),
        ]);
    }

    /**
     * Test TikTok API connection
     * 
     * @api {POST} /api/v1/tiktok/shops/{id}/test
     * @apiName TestTikTokConnection
     * @apiGroup TikTok OAuth
     */
    public function testConnection(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->getTenantId($request);

        $shop = TikTokShop::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->first();

        if (!$shop) {
            return response()->json([
                'success' => false,
                'message' => 'TikTok Shop not found',
            ], 404);
        }

        // Check if token needs refresh
        if ($shop->needsRefresh()) {
            if ($shop->canRefreshToken()) {
                $refreshed = $this->shopService->refreshToken($shop);
                if (!$refreshed) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Token expired and refresh failed',
                        'data' => [
                            'connected' => false,
                            'token_expired' => true,
                        ],
                    ], 401);
                }
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Token expired and cannot be refreshed. Please reconnect.',
                    'data' => [
                        'connected' => false,
                        'token_expired' => true,
                    ],
                ], 401);
            }
        }

        // Test API call
        try {
            $apiClient = new TikTokApiClient(
                config('tiktok.app_key'),
                config('tiktok.app_secret'),
                $shop->access_token,
                $shop->shop_cipher
            );

            $shopInfo = $apiClient->getShopInfo();

            return response()->json([
                'success' => true,
                'data' => [
                    'connected' => true,
                    'token_valid' => true,
                    'shop_info' => $shopInfo,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('TikTok connection test failed', [
                'shop_id' => $shop->shop_id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'API connection test failed: ' . $e->getMessage(),
                'data' => [
                    'connected' => false,
                    'error' => $e->getMessage(),
                ],
            ], 500);
        }
    }

    /**
     * Refresh TikTok access token
     * 
     * @api {POST} /api/v1/tiktok/shops/{id}/refresh
     * @apiName RefreshTikTokToken
     * @apiGroup TikTok OAuth
     */
    public function refreshToken(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->getTenantId($request);

        $shop = TikTokShop::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->first();

        if (!$shop) {
            return response()->json([
                'success' => false,
                'message' => 'TikTok Shop not found',
            ], 404);
        }

        if (!$shop->canRefreshToken()) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot refresh token. Refresh token may have expired.',
                'data' => [
                    'refreshed' => false,
                    'can_refresh' => false,
                ],
            ], 400);
        }

        $refreshed = $this->shopService->refreshToken($shop);

        return response()->json([
            'success' => $refreshed,
            'message' => $refreshed ? 'Token refreshed successfully' : 'Token refresh failed',
            'data' => [
                'refreshed' => $refreshed,
                'expires_at' => $shop->access_token_expired_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Disconnect TikTok Shop
     * 
     * @api {DELETE} /api/v1/tiktok/shops/{id}
     * @apiName DisconnectTikTokShop
     * @apiGroup TikTok OAuth
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->getTenantId($request);

        $shop = TikTokShop::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->first();

        if (!$shop) {
            return response()->json([
                'success' => false,
                'message' => 'TikTok Shop not found',
            ], 404);
        }

        $disconnected = $this->shopService->disconnect($shop);

        return response()->json([
            'success' => $disconnected,
            'message' => $disconnected ? 'Disconnected successfully' : 'Disconnect failed',
        ]);
    }

    /**
     * Get OAuth configuration status
     * 
     * @api {GET} /api/v1/tiktok/status
     * @apiName GetTikTokStatus
     * @apiGroup TikTok OAuth
     */
    public function status(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'configured' => $this->shopService->isConfigured(),
                'errors' => $this->shopService->getConfigErrors(),
            ],
        ]);
    }

    /**
     * Get tenant ID from request
     */
    protected function getTenantId(Request $request): int
    {
        // From authenticated user
        if ($request->user()?->tenant_id) {
            return $request->user()->tenant_id;
        }

        // From request header
        if ($request->header('X-Tenant-ID')) {
            return (int) $request->header('X-Tenant-ID');
        }

        // Default
        return 1;
    }
}
