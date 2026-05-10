# Backend Specification - Laravel

## 1. Project Structure

```
backend/
├── app/
│   ├── Console/Commands/           # Artisan commands
│   │   ├── Sync/
│   │   │   ├── SyncOrdersCommand.php
│   │   │   ├── SyncProductsCommand.php
│   │   │   └── SyncInventoryCommand.php
│   │   └── Setup/
│   │       └── InstallCommand.php
│   │
│   ├── Events/                     # Event classes
│   │   ├── Order/
│   │   │   ├── OrderCreated.php
│   │   │   ├── OrderPaid.php
│   │   │   └── OrderShipped.php
│   │   ├── Product/
│   │   │   └── ProductUpdated.php
│   │   └── Inventory/
│   │       └── LowStockAlert.php
│   │
│   ├── Exceptions/                 # Custom exceptions
│   │   ├── Handler.php
│   │   ├── BusinessException.php
│   │   └── IntegrationException.php
│   │
│   ├── Http/
│   │   ├── Controllers/Api/
│   │   │   ├── Auth/
│   │   │   │   ├── AuthController.php
│   │   │   │   ├── OAuthController.php
│   │   │   │   └── TenantController.php
│   │   │   │
│   │   │   ├── Product/
│   │   │   │   ├── ProductController.php
│   │   │   │   ├── ProductVariantController.php
│   │   │   │   └── ProductImageController.php
│   │   │   │
│   │   │   ├── Inventory/
│   │   │   │   ├── InventoryController.php
│   │   │   │   ├── WarehouseController.php
│   │   │   │   └── StockAdjustmentController.php
│   │   │   │
│   │   │   ├── Order/
│   │   │   │   ├── OrderController.php
│   │   │   │   ├── OrderItemController.php
│   │   │   │   └── OrderStatusController.php
│   │   │   │
│   │   │   ├── Store/
│   │   │   │   ├── StoreController.php
│   │   │   │   ├── StoreConnectionController.php
│   │   │   │   └── StoreSyncController.php
│   │   │   │
│   │   │   ├── Integration/
│   │   │   │   ├── TikTokController.php
│   │   │   │   ├── WebhookController.php
│   │   │   │   └── SyncController.php
│   │   │   │
│   │   │   └── Dashboard/
│   │   │       └── DashboardController.php
│   │   │
│   │   ├── Middleware/
│   │   │   ├── TenantMiddleware.php
│   │   │   ├── RateLimiter.php
│   │   │   └── ValidateSignature.php
│   │   │
│   │   ├── Requests/               # Form requests
│   │   │   ├── Product/
│   │   │   ├── Order/
│   │   │   └── Store/
│   │   │
│   │   └── Resources/              # API Resources
│   │       ├── ProductResource.php
│   │       ├── OrderResource.php
│   │       └── StoreResource.php
│   │
│   ├── Jobs/                       # Queue jobs
│   │   ├── Sync/
│   │   │   ├── SyncOrdersJob.php
│   │   │   ├── SyncProductsJob.php
│   │   │   └── SyncInventoryJob.php
│   │   ├── Process/
│   │   │   ├── ProcessOrderJob.php
│   │   │   └── SendNotificationJob.php
│   │   └── Webhook/
│   │       └── ProcessWebhookJob.php
│   │
│   ├── Listeners/                  # Event listeners
│   │   ├── Order/
│   │   │   ├── UpdateInventoryOnOrder.php
│   │   │   └── SendOrderConfirmation.php
│   │   └── Sync/
│   │       └── HandleSyncCompletion.php
│   │
│   ├── Models/
│   │   ├── Tenant.php
│   │   ├── User.php
│   │   ├── Store.php
│   │   ├── Product.php
│   │   ├── ProductVariant.php
│   │   ├── ProductImage.php
│   │   ├── Warehouse.php
│   │   ├── Inventory.php
│   │   ├── InventoryMovement.php
│   │   ├── Order.php
│   │   ├── OrderItem.php
│   │   ├── StoreOrder.php
│   │   ├── ShippingProvider.php
│   │   └── IntegrationLog.php
│   │
│   ├── Observers/                  # Model observers
│   │   ├── ProductObserver.php
│   │   ├── OrderObserver.php
│   │   └── InventoryObserver.php
│   │
│   ├── Repositories/               # Data access layer
│   │   ├── Contracts/              # Repository interfaces
│   │   │   ├── ProductRepositoryInterface.php
│   │   │   ├── OrderRepositoryInterface.php
│   │   │   └── InventoryRepositoryInterface.php
│   │   │
│   │   ├── ProductRepository.php
│   │   ├── OrderRepository.php
│   │   ├── InventoryRepository.php
│   │   └── StoreRepository.php
│   │
│   ├── Services/                   # Business logic
│   │   ├── Auth/
│   │   │   ├── AuthService.php
│   │   │   ├── TenantService.php
│   │   │   └── SSOService.php
│   │   │
│   │   ├── Product/
│   │   │   ├── ProductService.php
│   │   │   ├── ProductSyncService.php
│   │   │   └── ProductPricingService.php
│   │   │
│   │   ├── Inventory/
│   │   │   ├── InventoryService.php
│   │   │   ├── StockAllocationService.php
│   │   │   └── InventoryValuationService.php
│   │   │
│   │   ├── Order/
│   │   │   ├── OrderService.php
│   │   │   ├── OrderProcessingService.php
│   │   │   ├── OrderCalculatorService.php
│   │   │   └── ShippingService.php
│   │   │
│   │   ├── Store/
│   │   │   ├── StoreService.php
│   │   │   ├── StoreConnectionService.php
│   │   │   └── StoreSyncService.php
│   │   │
│   │   └── Integration/
│   │       ├── IntegrationService.php
│   │       ├── TikTokService.php
│   │       ├── WebhookService.php
│   │       └── SyncOrchestrator.php
│   │
│   └── Providers/
│       ├── AppServiceProvider.php
│       ├── AuthServiceProvider.php
│       ├── EventServiceProvider.php
│       └── RepositoryServiceProvider.php
│
├── config/
│   ├── app.php
│   ├── database.php
│   ├── queue.php
│   ├── cache.php
│   ├── services.php                 # External services config
│   ├── tiktok.php                   # TikTok API config
│   ├── multi-tenant.php             # Tenant configuration
│   └── pricing.php                  # Pricing rules config
│
├── database/
│   ├── migrations/
│   │   ├── 2026_05_01_000001_create_tenants_table.php
│   │   ├── 2026_05_01_000002_create_users_table.php
│   │   ├── 2026_05_01_000003_create_stores_table.php
│   │   ├── 2026_05_01_000004_create_warehouses_table.php
│   │   ├── 2026_05_01_000005_create_products_table.php
│   │   ├── 2026_05_01_000006_create_product_variants_table.php
│   │   ├── 2026_05_01_000007_create_inventory_table.php
│   │   ├── 2026_05_01_000008_create_inventory_movements_table.php
│   │   ├── 2026_05_01_000009_create_orders_table.php
│   │   ├── 2026_05_01_000010_create_order_items_table.php
│   │   ├── 2026_05_01_000011_create_store_orders_table.php
│   │   └── ...
│   │
│   └── seeders/
│       ├── TenantSeeder.php
│       └── ShippingProviderSeeder.php
│
├── routes/
│   ├── api.php
│   ├── webhooks.php                 # Webhook routes (no auth)
│   └── console.php
│
├── tests/
│   ├── Unit/
│   │   ├── Services/
│   │   │   ├── OrderServiceTest.php
│   │   │   ├── InventoryServiceTest.php
│   │   │   └── PricingServiceTest.php
│   │   └── Models/
│   │       └── OrderTest.php
│   │
│   └── Feature/
│       ├── Auth/
│       │   └── LoginTest.php
│       ├── Products/
│       │   └── ProductCrudTest.php
│       └── Orders/
│           └── OrderCreationTest.php
│
├── docker/
│   ├── Dockerfile
│   └── docker-compose.yml
│
├── .env.example
├── composer.json
└── phpunit.xml
```

---

## 2. Core Configuration

### 2.1 composer.json Dependencies

```json
{
    "require": {
        "php": "^8.2",
        "laravel/framework": "^11.0",
        "laravel/sanctum": "^4.0",
        "laravel/horizon": "^5.0",
        "tymon/jwt-auth": "^2.0",
        "socialiteproviders/tiktok": "^4.0",
        "socialiteproviders/google": "^4.0",
        "socialiteproviders/github": "^4.0",
        "predis/predis": "^2.0",
        "meilisearch/meilisearch-php": "^1.0",
        "spatie/laravel-data": "^4.0",
        "spatie/laravel-permission": "^6.0"
    }
}
```

### 2.2 Environment Variables

```env
# Application
APP_NAME="CMB ECOM"
APP_ENV=production
APP_DEBUG=false

# Database
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=cmb_ecom
DB_USERNAME=
DB_PASSWORD=

# Redis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379

# TikTok API
TIKTOK_APP_ID=
TIKTOK_APP_SECRET=
TIKTOK_WEBHOOK_SECRET=

# SSO
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GITHUB_CLIENT_ID=
GITHUB_CLIENT_SECRET=

# Storage
AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
AWS_DEFAULT_REGION=ap-southeast-1
AWS_BUCKET=

# Mail
MAIL_MAILER=ses
```

---

## 3. API Routes Structure

### 3.1 Route Groups

```php
// Public routes (no auth)
Route::prefix('v1')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::get('/auth/oauth/{provider}', [OAuthController::class, 'redirect']);
    Route::get('/auth/oauth/{provider}/callback', [OAuthController::class, 'callback']);
    
    // Webhooks (signed request validation)
    Route::post('/webhooks/tiktok', [WebhookController::class, 'tiktok'])
        ->middleware('validate.signature');
});

// Authenticated routes (JWT)
Route::prefix('v1')->middleware(['auth:sanctum', 'tenant'])->group(function () {
    
    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index']);
    
    // Products
    Route::apiResource('products', ProductController::class);
    Route::apiResource('products.variants', ProductVariantController::class);
    Route::post('products/{id}/images', [ProductImageController::class, 'store']);
    
    // Inventory
    Route::apiResource('inventory', InventoryController::class);
    Route::apiResource('warehouses', WarehouseController::class);
    Route::post('inventory/adjust', [StockAdjustmentController::class, 'store']);
    Route::get('inventory/valuation', [InventoryController::class, 'valuation']);
    
    // Orders
    Route::apiResource('orders', OrderController::class);
    Route::post('orders/{id}/process', [OrderController::class, 'process']);
    Route::post('orders/{id}/cancel', [OrderController::class, 'cancel']);
    Route::get('orders/{id}/tracking', [OrderController::class, 'tracking']);
    
    // Stores
    Route::apiResource('stores', StoreController::class);
    Route::post('stores/{id}/connect', [StoreConnectionController::class, 'connect']);
    Route::post('stores/{id}/disconnect', [StoreConnectionController::class, 'disconnect']);
    Route::post('stores/{id}/sync', [StoreSyncController::class, 'sync']);
    Route::get('stores/{id}/sync/status', [StoreSyncController::class, 'status']);
    
    // Integration
    Route::get('integrations/tiktok/auth', [TikTokController::class, 'auth']);
    Route::post('integrations/tiktok/sync', [SyncController::class, 'tiktok']);
});
```

---

## 4. Service Layer Design

### 4.1 Order Processing Flow

```mermaid
flowchart TD
    A[New Order] --> B[Validate Order]
    B --> C{Valid?}
    C -->|No| D[Return Error]
    C -->|Yes| E[Check Inventory]
    E --> F{Stock Available?}
    F -->|No| G[Reserve Stock - Backorder]
    F -->|Yes| H[Allocate Stock]
    H --> I[Calculate Totals]
    G --> I
    I --> J[Apply Discounts]
    J --> K[Calculate Shipping]
    K --> L[Generate Order]
    L --> M[Create Fulfillment]
    M --> N[Send Notifications]
    N --> O[Complete]
```

### 4.2 Inventory Valuation Service

```php
class InventoryValuationService
{
    public function calculateAverageCost(ProductVariant $variant): float;
    public function calculateFIFOCost(ProductVariant $variant, int $quantity): float;
    public function getValuationReport(Tenant $tenant, DateTime $date): array;
    public function getProfitMargin(Product $product): array;
}
```

### 4.3 Sync Orchestrator

```php
class SyncOrchestrator
{
    public function syncAll(Store $store): SyncResult;
    public function syncOrders(Store $store, DateRange $range): SyncResult;
    public function syncProducts(Store $store): SyncResult;
    public function syncInventory(Store $store): SyncResult;
}
```

---

## 5. Multi-Tenant Implementation

### 5.1 Tenant Middleware

```php
class TenantMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        
        if (!$user->tenant_id) {
            throw new BusinessException('User has no tenant association');
        }
        
        Tenant::setCurrent($user->tenant);
        
        return $next($request);
    }
}
```

### 5.2 Global Scope

```php
trait BelongsToTenant
{
    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder) {
            if (Tenant::current()) {
                $builder->where('tenant_id', Tenant::current()->id);
            }
        });
    }
}
```

---

## 6. Queue Jobs

### 6.1 Order Sync Job

```php
class SyncOrdersJob implements ShouldQueue
{
    public int $tries = 3;
    public int $backoff = 60;
    
    public function handle(TikTokService $tiktok, OrderRepository $orders)
    {
        $orders = $tiktok->fetchNewOrders();
        
        foreach ($orders as $storeOrder) {
            ProcessStoreOrderJob::dispatch($storeOrder);
        }
    }
}
```

### 6.2 Process Store Order Job

```php
class ProcessStoreOrderJob implements ShouldQueue
{
    public function handle(
        SyncOrchestrator $orchestrator,
        OrderService $orderService
    ) {
        $localOrder = $orchestrator->createOrUpdateOrder($this->storeOrder);
        
        if ($localOrder->shouldAutoProcess()) {
            ProcessOrderJob::dispatch($localOrder);
        }
    }
}
```

---

## 7. Testing Strategy

### 7.1 Test Coverage Targets

| Layer | Coverage Target |
|-------|-----------------|
| Services | 80%+ |
| Repositories | 70%+ |
| Controllers | 60%+ |
| Overall | 70%+ |

### 7.2 Test Types

- **Unit Tests:** Service logic, calculations
- **Feature Tests:** API endpoints, workflows
- **Integration Tests:** External API mocking
- **E2E Tests:** Full order flow, sync processes

---

## 8. Performance Considerations

### 8.1 Caching Strategy

| Data | Cache TTL | Invalidation |
|------|-----------|--------------|
| Products List | 5 min | On product update |
| Product Details | 15 min | On product update |
| Inventory Levels | 1 min | On stock change |
| Store Config | 30 min | On store update |

### 8.2 Database Indexes

```php
// Products
$table->index(['tenant_id', 'status']);
$table->index(['tenant_id', 'sku']);
$table->index(['tenant_id', 'created_at']);

// Orders
$table->index(['tenant_id', 'status']);
$table->index(['tenant_id', 'store_id', 'created_at']);
$table->index(['store_order_id']);

// Inventory
$table->index(['tenant_id', 'variant_id', 'warehouse_id']);
```

---

**Document Version:** 1.0.0
**Last Updated:** 2026-05-07
