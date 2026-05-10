# Performance Specification

## 1. Overview

This document outlines performance requirements, benchmarks, optimization strategies, and monitoring for the CMB ECOM Multi-Platform system. Performance is critical for user experience and operational efficiency.

---

## 2. Performance Targets

### 2.1 API Response Time (P95)

| Endpoint Category | Target | Warning | Critical |
|------------------|--------|---------|----------|
| Simple read operations | < 100ms | 200ms | 500ms |
| Complex queries (reports) | < 500ms | 1000ms | 3000ms |
| Write operations | < 300ms | 500ms | 1000ms |
| File uploads | < 2000ms | 5000ms | 10000ms |
| External API calls (TikTok) | < 5000ms | 10000ms | 30000ms |

### 2.2 System Capacity

| Metric | Target | Maximum |
|--------|--------|---------|
| Concurrent users per tenant | 1,000 | 5,000 |
| API requests per minute | 10,000 | 50,000 |
| Orders synced per hour | 100,000 | 500,000 |
| Products per tenant | 100,000 | 1,000,000 |
| Database connections | 100 | 500 |

### 2.3 Availability

| Metric | Target |
|--------|--------|
| Uptime SLA | 99.9% |
| Planned maintenance | < 4 hours/month |
| Unplanned downtime | < 45 minutes/month |
| Recovery Time Objective (RTO) | 4 hours |
| Recovery Point Objective (RPO) | 1 hour |

---

## 3. Performance Benchmarks

### 3.1 API Benchmarks

```bash
# Test command: wrk -t12 -c400 -d30s http://api.example.com/v1/products

# Product List (20 items, cached)
Requests/sec: 2,500
Latency P50: 45ms
Latency P95: 120ms
Latency P99: 250ms

# Product Detail (with variants, cached)
Requests/sec: 1,800
Latency P50: 65ms
Latency P95: 180ms
Latency P99: 400ms

# Order Create
Requests/sec: 500
Latency P50: 180ms
Latency P95: 450ms
Latency P99: 800ms

# Order List (50 items, complex filters)
Requests/sec: 400
Latency P50: 250ms
Latency P95: 600ms
Latency P99: 1200ms
```

### 3.2 Database Benchmarks

```sql
-- Query performance targets
EXPLAIN ANALYZE
SELECT * FROM orders
WHERE tenant_id = $1
  AND status = 'pending'
  AND created_at > NOW() - INTERVAL '7 days'
ORDER BY created_at DESC
LIMIT 50;

-- Target: < 50ms with proper indexes
-- Actual: ~35ms (index scan)
```

### 3.3 Sync Performance

| Sync Type | Batch Size | Target Time | Throughput |
|-----------|------------|-------------|------------|
| Order Sync (TikTok) | 100 orders | < 30s | 200/min |
| Product Sync | 50 products | < 60s | 50/min |
| Inventory Sync | 50 SKUs | < 20s | 150/min |

---

## 4. Optimization Strategies

### 4.1 Database Optimization

#### Index Strategy

```sql
-- Add missing indexes for common queries

-- Products: filter + search
CREATE INDEX idx_products_tenant_status_created
    ON products(tenant_id, status, created_at DESC)
    WHERE deleted_at IS NULL;

CREATE INDEX idx_products_tenant_category
    ON products(tenant_id, category);

CREATE INDEX idx_products_sku_tenant
    ON products(sku, tenant_id)
    WHERE deleted_at IS NULL;

-- Orders: common filters
CREATE INDEX idx_orders_tenant_status_created
    ON orders(tenant_id, status, created_at DESC)
    WHERE deleted_at IS NULL;

CREATE INDEX idx_orders_tenant_store_status
    ON orders(tenant_id, store_id, status);

CREATE INDEX idx_orders_customer_phone
    ON orders(customer_phone);

-- Inventory: stock queries
CREATE INDEX idx_inventory_tenant_variant_warehouse
    ON inventory(tenant_id, variant_id, warehouse_id);

CREATE INDEX idx_inventory_low_stock
    ON inventory(tenant_id, quantity, low_stock_threshold)
    WHERE quantity <= low_stock_threshold;

-- Product mappings: lookup
CREATE INDEX idx_mappings_tenant_variant
    ON product_platform_mappings(tenant_id, product_variant_id);

CREATE INDEX idx_mappings_platform_sku
    ON product_platform_mappings(platform, platform_sku);

-- Composite indexes for reporting
CREATE INDEX idx_orders_daily_stats
    ON orders(tenant_id, DATE(created_at), status);
```

#### Query Optimization

```php
// ❌ BAD: N+1 query problem
$orders = Order::all();
foreach ($orders as $order) {
    echo $order->customer->name;
    echo $order->store->name;
    foreach ($order->items as $item) {
        echo $item->product->name;
    }
}

// ✅ GOOD: Eager loading
$orders = Order::with([
    'customer:id,name,email',
    'store:id,name',
    'items.product:id,name,sku'
])
->where('tenant_id', $tenantId)
->where('status', $status)
->paginate(50);

// ✅ GOOD: Cursor pagination for large datasets
$orders = Order::where('tenant_id', $tenantId)
    ->cursorPaginate(50);
```

#### Connection Pooling

```php
// config/database.php
'pgsql' => [
    'driver' => 'pgsql',
    // ...
    'options' => [
        PDO::ATTR_PERSISTENT => true,
    ],
],

// Laravel's connection pool settings
'pool' => [
    'min_connections' => 10,
    'max_connections' => 100,
    'connect_timeout' => 10.0,
    'idle_timeout' => 60.0,
],
```

### 4.2 Caching Strategy

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    CACHING LAYERS                                                    │
└─────────────────────────────────────────────────────────────────────────────┘

┌─────────────────┐     ┌─────────────────┐     ┌─────────────────┐
│  Application    │     │     Redis       │     │     CDN         │
│  In-Memory      │────▶│  Distributed    │────▶│   Static       │
│  (Array Cache)  │     │    Cache        │     │   Assets        │
└─────────────────┘     └─────────────────┘     └─────────────────┘
     < 1ms                 1-5ms                  < 50ms
```

#### Cache Keys

```php
// Cache key conventions
[
    'products:list:{tenant_id}:{filters_hash}' => 'Product list (5 min)',
    'products:detail:{product_id}' => 'Product detail (15 min)',
    'products:count:{tenant_id}' => 'Product count (5 min)',
    
    'orders:list:{tenant_id}:{filters_hash}' => 'Order list (2 min)',
    'orders:detail:{order_id}' => 'Order detail (5 min)',
    
    'inventory:levels:{variant_id}' => 'Stock level (1 min)',
    'inventory:summary:{tenant_id}' => 'Inventory summary (5 min)',
    
    'stores:list:{tenant_id}' => 'Store list (15 min)',
    'stores:connection:{store_id}' => 'Connection status (1 min)',
    
    'user:permissions:{user_id}' => 'User permissions (30 min)',
    'tenant:settings:{tenant_id}' => 'Tenant settings (30 min)',
];
```

#### Cache Tags

```php
// Cache invalidation with tags
Cache::tags(['products', "tenant:{$tenantId}"])->remember(
    "products:detail:{$productId}",
    900,
    fn() => Product::with(['variants', 'images'])->find($productId)
);

// Invalidate on update
Cache::tags(['products'])->forget("products:detail:{$productId}");
Cache::tags(["tenant:{$tenantId}"])->flush();
```

### 4.3 API Response Optimization

```php
// Response caching middleware
class CacheResponse
{
    public function handle(Request $request, Closure $next)
    {
        $cacheKey = $this->generateCacheKey($request);
        
        if ($cached = Cache::get($cacheKey)) {
            return response()->json(json_decode($cached));
        }
        
        $response = $next($request);
        
        if ($response->isSuccessful()) {
            Cache::put($cacheKey, $response->getContent(), $this->ttl);
        }
        
        return $response;
    }
}

// Selective field loading
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Always load essential fields
        $data = [
            'id' => $this->id,
            'name' => $this->name,
            'sku' => $this->sku,
            'status' => $this->status,
        ];
        
        // Conditional fields based on request
        if ($request->has('include') && $request->include === 'variants') {
            $data['variants'] = ProductVariantResource::collection($this->variants);
        }
        
        if ($request->has('include') && $request->include === 'stock') {
            $data['total_stock'] = $this->total_stock;
        }
        
        return $data;
    }
}
```

### 4.4 Queue Optimization

```php
// config/queue.php
'redis' => [
    'driver' => 'redis',
    'connection' => 'default',
    'queue' => env('REDIS_QUEUE', 'default'),
    'retry_after' => 90,
    'block_for' => 5,
],

// Separate queues by priority
// dispatch: $job->onQueue('high');  // Critical sync, webhooks
// dispatch: $job->onQueue('default'); // Normal operations
// dispatch: $job->onQueue('low');     // Reports, notifications

// Chunk processing for large jobs
class SyncOrdersJob implements ShouldQueue
{
    public function handle(): void
    {
        // ❌ BAD: Load all at once
        // $orders = TikTokAPI::getOrders(); // 10,000 orders
        
        // ✅ GOOD: Process in chunks
        TikTokAPI::getOrdersChunked(function ($order) {
            $this->processOrder($order);
            $this->releaseMemory();
        }, $params);
    }
    
    private function releaseMemory(): void
    {
        gc_collect_cycles();
    }
}
```

### 4.5 Async Processing

```php
// Deferred/Async operations
class OrderController extends Controller
{
    // Immediate response for user
    public function create(CreateOrderRequest $request): JsonResponse
    {
        $order = DB::transaction(function () use ($request) {
            $order = $this->orderService->create($request->validated());
            
            // Dispatch heavy operations to queue
            SendOrderConfirmation::dispatch($order)->onQueue('low');
            UpdateAnalytics::dispatch($order)->onQueue('low');
            SyncToPlatform::dispatch($order)->onQueue('default');
            
            return $order;
        });
        
        return response()->json([
            'success' => true,
            'data' => new OrderResource($order),
        ], 201);
    }
}
```

---

## 5. Load Testing

### 5.1 Test Scenarios

```yaml
# k6 load test scenarios
scenarios:
  smoke:
    executor: constant-vus
    vus: 10
    duration: 1m
    tags:
      type: smoke
    
  load:
    executor: ramp-vus
    startVUs: 0
    stages:
      - duration: 2m, target: 100
      - duration: 5m, target: 100
      - duration: 2m, target: 0
    tags:
      type: load
      
  stress:
    executor: ramp-vus
    startVUs: 0
    stages:
      - duration: 2m, target: 200
      - duration: 5m, target: 200
      - duration: 2m, target: 0
    tags:
      type: stress
      
  spike:
    executor: spike
    stages:
      - duration: 10s, target: 100
      - duration: 1m, target: 1000
      - duration: 10s, target: 100
    tags:
      type: spike
```

### 5.2 Test Endpoints

```typescript
// k6 test script
export const options = {
    stages: [
        { duration: '2m', target: 100 },
        { duration: '5m', target: 100 },
        { duration: '2m', target: 0 },
    ],
};

export default function () {
    const baseUrl = 'https://api.cmb-ecom.com/v1';
    
    // Test: Product list
    http.get(`${baseUrl}/products?per_page=20`, {
        tags: { name: 'ProductList' },
    });
    
    // Test: Order create
    http.post(`${baseUrl}/orders`, JSON.stringify({
        customer_name: 'Test Customer',
        items: [{ sku: 'TEST001', quantity: 1 }],
    }), {
        tags: { name: 'OrderCreate' },
    });
}
```

---

## 6. Monitoring & Alerting

### 6.1 Key Metrics

| Metric | Description | Target | Alert |
|--------|-------------|--------|-------|
| api_request_duration_p95 | P95 response time | < 200ms | > 500ms |
| api_error_rate | Error percentage | < 1% | > 5% |
| db_query_duration | Average query time | < 50ms | > 200ms |
| queue_size | Pending jobs | < 1000 | > 5000 |
| cache_hit_rate | Cache efficiency | > 80% | < 60% |
| db_connections_active | Active connections | < 50 | > 100 |

### 6.2 APM Integration

```php
// Laravel Telescope / Scout APM integration
// Track slow queries
Telescope::tagQueries(function ($query) {
    if ($query->slow > 100) {
        return ['slow-query'];
    }
});

// Track external API calls
Http::withTags(['tiktok-api'])->post('https://api.tiktok.com/...');
```

### 6.3 Alert Rules

```yaml
# Alertmanager rules
groups:
  - name: api-performance
    rules:
      - alert: HighResponseTime
        expr: histogram_quantile(0.95, rate(http_request_duration_seconds[5m])) > 0.5
        for: 5m
        labels:
          severity: warning
        annotations:
          summary: "High API response time"
          
      - alert: CriticalResponseTime
        expr: histogram_quantile(0.95, rate(http_request_duration_seconds[5m])) > 1
        for: 2m
        labels:
          severity: critical
          
      - alert: HighErrorRate
        expr: rate(http_errors_total[5m]) / rate(http_requests_total[5m]) > 0.05
        for: 5m
        labels:
          severity: critical
```

---

## 7. Performance Checklist

### Pre-Launch

- [ ] Load testing completed (smoke, load, stress)
- [ ] All slow queries optimized (< 100ms)
- [ ] Caching implemented for read-heavy endpoints
- [ ] Database indexes verified
- [ ] Connection pooling configured
- [ ] Queue workers scaled appropriately
- [ ] APM monitoring enabled
- [ ] Alert thresholds configured
- [ ] CDN configured for static assets

### Ongoing

- [ ] Weekly performance review
- [ ] Monthly load testing
- [ ] Quarterly capacity planning
- [ ] Quarterly penetration testing
- [ ] Cache hit rate monitoring
- [ ] Database connection monitoring
- [ ] Queue backlog monitoring

---

## 8. Related Documents

- [ARCHITECTURE.md](./ARCHITECTURE.md) - Caching & queue architecture
- [PIPELINE.md](./PIPELINE.md) - CI/CD performance checks
- [SPEC-backend.md](./SPEC-backend.md) - Backend performance considerations

---

**Document Version:** 1.0.0
**Last Updated:** 2026-05-08
