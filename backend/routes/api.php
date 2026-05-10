<?php

use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Auth\OAuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\StoreController;
use App\Http\Controllers\Api\ParserController;
use App\Http\Controllers\Api\Product\ProductController;
use App\Http\Controllers\Api\Product\ProductVariantController;
use App\Http\Controllers\Api\Product\ProductPlatformMappingController;
use App\Http\Controllers\Api\Inventory\InventoryController;
use App\Http\Controllers\Api\Order\OrderController;
use App\Http\Controllers\Api\Order\OrderWorkflowController;
use App\Http\Controllers\Api\Integration\TikTokController;
use App\Http\Controllers\Api\Integration\TikTokWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// Health check
Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'timestamp' => now()->toIso8601String(),
    ]);
});

// Public routes
Route::prefix('v1')->group(function () {
    // Authentication
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);

        // OAuth
        Route::get('/oauth/{provider}', [OAuthController::class, 'redirect']);
        Route::get('/oauth/{provider}/callback', [OAuthController::class, 'callback']);
    });

    // Webhooks (signed request validation)
    Route::post('/webhooks/tiktok', [TikTokWebhookController::class, 'handle'])
        ->name('webhooks.tiktok');
    Route::get('/webhooks/tiktok/verify', [TikTokWebhookController::class, 'verify'])
        ->name('webhooks.tiktok.verify');
});

// Protected routes
Route::prefix('v1')->middleware(['auth:sanctum', 'tenant'])->group(function () {
    // Authentication
    Route::prefix('auth')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/refresh', [AuthController::class, 'refresh']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::put('/me', [AuthController::class, 'updateProfile']);
        Route::put('/password', [AuthController::class, 'updatePassword']);

        // OAuth session management
        Route::post('/oauth/logout', [OAuthController::class, 'logout']);
        Route::post('/oauth/revoke-all', [OAuthController::class, 'revokeAllTokens']);
    });

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Products
    Route::apiResource('products', ProductController::class);
    Route::post('/products/{product}/duplicate', [ProductController::class, 'duplicate']);
    Route::get('/products/categories', [ProductController::class, 'categories']);
    Route::post('/products/{product}/variants/generate', [ProductController::class, 'generateVariants']);
    Route::post('/products/{product}/variants', [ProductController::class, 'addVariant']);
    Route::put('/products/{product}/variants/{variant}', [ProductController::class, 'updateVariant']);
    Route::delete('/products/{product}/variants/{variant}', [ProductController::class, 'deleteVariant']);
    Route::post('/products/{product}/images', [ProductController::class, 'addImages']);
    Route::delete('/products/{product}/images/{image}', [ProductController::class, 'deleteImage']);
    Route::post('/products/{product}/images/{image}/primary', [ProductController::class, 'setPrimaryImage']);
    Route::apiResource('products.variants', ProductVariantController::class);

    // Product Platform Mappings (SKU mapping for multi-platform)
    Route::prefix('product-mappings')->group(function () {
        Route::get('/', [ProductPlatformMappingController::class, 'index']);
        Route::post('/', [ProductPlatformMappingController::class, 'store']);
        Route::get('/stats', [ProductPlatformMappingController::class, 'stats']);
        Route::post('/auto-match', [ProductPlatformMappingController::class, 'autoMatch']);
        Route::get('/unmapped', [ProductPlatformMappingController::class, 'unmappedProducts']);
        Route::get('/variant/{variantId}', [ProductPlatformMappingController::class, 'getByVariant']);
        Route::get('/{id}', [ProductPlatformMappingController::class, 'show']);
        Route::put('/{id}', [ProductPlatformMappingController::class, 'update']);
        Route::delete('/{id}', [ProductPlatformMappingController::class, 'destroy']);
        Route::post('/{id}/sync-stock', [ProductPlatformMappingController::class, 'syncStock']);
        Route::post('/{id}/sync-price', [ProductPlatformMappingController::class, 'syncPrice']);
    });

    // Inventory
    Route::get('/inventory', [InventoryController::class, 'index']);
    Route::get('/inventory/summary', [InventoryController::class, 'summary']);
    Route::get('/inventory/low-stock', [InventoryController::class, 'lowStock']);
    Route::post('/inventory/adjust', [InventoryController::class, 'adjustStock']);
    Route::post('/inventory/transfer', [InventoryController::class, 'transferStock']);
    Route::get('/inventory/movements', [InventoryController::class, 'movements']);

    // Orders
    Route::apiResource('orders', OrderController::class);
    Route::post('/orders/{order}/process', [OrderController::class, 'process']);
    Route::post('/orders/{order}/status', [OrderController::class, 'updateStatus']);
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel']);
    Route::get('/orders/{order}/timeline', [OrderController::class, 'timeline']);
    Route::post('/orders/{order}/fulfillment', [OrderController::class, 'addFulfillment']);
    Route::get('/orders/{order}/tracking', [OrderController::class, 'tracking']);
    Route::get('/orders/stats', [OrderController::class, 'stats']);
    Route::get('/orders/export', [OrderController::class, 'export']);
    // Bulk actions
    Route::post('/orders/bulk/status', [OrderController::class, 'bulkUpdateStatus']);
    Route::post('/orders/bulk/print-waybill', [OrderController::class, 'bulkPrintWaybill']);
    Route::post('/orders/{order}/split', [OrderController::class, 'splitOrder']);

    // Order Workflow (chi tiết workflow đơn hàng)
    Route::prefix('orders/{order}/workflow')->group(function () {
        Route::get('/', [OrderWorkflowController::class, 'show']);
        Route::post('/confirm', [OrderWorkflowController::class, 'confirm']);
        Route::post('/prepare', [OrderWorkflowController::class, 'startPreparing']);
        Route::post('/ready-to-print', [OrderWorkflowController::class, 'readyToPrint']);
        Route::post('/print', [OrderWorkflowController::class, 'print']);
        Route::post('/handover', [OrderWorkflowController::class, 'handOver']);
        Route::post('/confirm-pickup', [OrderWorkflowController::class, 'confirmPickup']);
        Route::post('/in-transit', [OrderWorkflowController::class, 'inTransit']);
        Route::post('/delivered', [OrderWorkflowController::class, 'delivered']);
        Route::post('/delivery-failed', [OrderWorkflowController::class, 'deliveryFailed']);
        Route::post('/carrier-event', [OrderWorkflowController::class, 'carrierEvent']);
    });

    // Bulk workflow actions
    Route::post('/orders/workflow/bulk-ready-to-print', [OrderWorkflowController::class, 'bulkReadyToPrint']);
    Route::post('/orders/workflow/bulk-print', [OrderWorkflowController::class, 'bulkPrint']);

    // Stores
    Route::apiResource('stores', StoreController::class);
    Route::post('/stores/{store}/connect', [StoreController::class, 'connect']);
    Route::post('/stores/{store}/disconnect', [StoreController::class, 'disconnect']);
    Route::post('/stores/{store}/sync', [StoreController::class, 'sync']);

    // Warehouses
    Route::apiResource('warehouses', \App\Http\Controllers\Api\Inventory\WarehouseController::class);

    // Parser
    Route::prefix('parser')->group(function () {
        Route::get('/status', [ParserController::class, 'status']);
        Route::post('/dispatch', [ParserController::class, 'dispatch']);
        Route::post('/dispatch-batch', [ParserController::class, 'dispatchBatch']);
    });

    // TikTok Integration
    Route::prefix('tiktok')->group(function () {
        Route::get('/auth', [TikTokController::class, 'auth']);
        Route::get('/callback', [TikTokController::class, 'callback']);
        Route::get('/shops/{store}', [TikTokController::class, 'getShops']);
        Route::get('/status/{store}', [TikTokController::class, 'syncStatus']);
        Route::post('/sync/{store}', [TikTokController::class, 'sync']);
        Route::post('/test/{store}', [TikTokController::class, 'testConnection']);
        Route::post('/refresh/{store}', [TikTokController::class, 'refreshToken']);
        Route::post('/disconnect/{store}', [TikTokController::class, 'disconnect']);
    });
});
