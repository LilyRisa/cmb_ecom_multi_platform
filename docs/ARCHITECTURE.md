# System Architecture

## 1. High-Level Architecture

```mermaid
flowchart TB
    subgraph Client["Frontend Layer (ReactJS)"]
        A[Web App]
        B[Mobile PWA]
    end

    subgraph CDN["CDN / Load Balancer"]
        C[CloudFlare / AWS CloudFront]
    end

    subgraph Backend["Application Layer (Laravel)"]
        D[API Gateway]
        E[Laravel API]
        F[Laravel Workers]
        G[Scheduler]
    end

    subgraph Services["Business Services"]
        H[Product Service]
        I[Order Service]
        J[Inventory Service]
        K[Sync Service]
    end

    subgraph Data["Data Layer"]
        L[(PostgreSQL)]
        M[(Redis Cache)]
        N[(Meilisearch)]
    end

    subgraph External["External Integrations"]
        O[TikTok API]
        P[Shopee API]
        Q[Email/SMS Services]
    end

    A --> C
    B --> C
    C --> D
    D --> E
    E --> H
    E --> I
    E --> J
    E --> K
    H --> L
    I --> L
    J --> L
    K --> O
    K --> P
    E --> M
    M -.-> N
```

---

## 2. Deployment Architecture (Cloud)

```mermaid
flowchart TB
    subgraph Cloud["AWS / GCP Cloud"]
        subgraph Edge["Edge Layer"]
            R[CloudFront CDN]
            S[Route 53 DNS]
        end

        subgraph Infra["Infrastructure"]
            T[ECS Cluster]
            U[Auto Scaling Group]
        end

        subgraph AppContainers["Application Containers"]
            V[API Container 1]
            W[API Container 2]
            X[Worker Container 1]
            Y[Worker Container 2]
        end

        subgraph DataLayer["Data Layer"]
            Z[(RDS PostgreSQL)]
            AA[(ElastiCache Redis)]
            AB[(S3 Storage)]
        end

        subgraph Queue["Message Queue"]
            AC[SQS Queue]
        end
    end

    S --> R
    R --> T
    T --> U
    U --> V
    U --> W
    U --> X
    U --> Y
    V --> Z
    V --> AA
    X --> AC
    Y --> AC
    AC --> Z
```

---

## 3. Backend Architecture

### 3.1 Application Structure

```
┌─────────────────────────────────────────────────────────┐
│                    API Gateway                           │
│            (Rate Limiting, Auth, Routing)               │
└─────────────────────────────────────────────────────────┘
                           │
                           ▼
┌─────────────────────────────────────────────────────────┐
│               Laravel Application                        │
├─────────────────────────────────────────────────────────┤
│  ┌─────────────┐  ┌─────────────┐  ┌─────────────┐     │
│  │ Controllers │  │ Middleware  │  │  Resources  │     │
│  └──────┬──────┘  └─────────────┘  └─────────────┘     │
│         │                                                │
│         ▼                                                │
│  ┌─────────────────────────────────────────────────┐   │
│  │              Service Layer                        │   │
│  │  AuthService │ ProductService │ OrderService    │   │
│  │  InventorySvc │ SyncService │ PricingService   │   │
│  └─────────────────────────────────────────────────┘   │
│                          │                               │
│         ┌────────────────┼────────────────┐              │
│         ▼                ▼                ▼              │
│  ┌─────────────┐  ┌─────────────┐  ┌─────────────┐     │
│  │ Repository  │  │   Events    │  │   Jobs      │     │
│  │   Layer     │  │  /Listeners │  │  (Queues)   │     │
│  └─────────────┘  └─────────────┘  └─────────────┘     │
└─────────────────────────────────────────────────────────┘
                           │
         ┌─────────────────┼─────────────────┐
         ▼                 ▼                 ▼
   ┌──────────┐     ┌──────────┐      ┌──────────┐
   │PostgreSQL│     │  Redis   │      │ External │
   │ Database │     │  Cache   │      │   APIs   │
   └──────────┘     └──────────┘      └──────────┘
```

### 3.2 Service Layer Pattern

```php
// Example: Order Service Flow
class OrderService
{
    public function __construct(
        private OrderRepository $orders,
        private InventoryService $inventory,
        private PricingService $pricing,
        private EventDispatcher $events
    ) {}

    public function create(CreateOrderDTO $dto): Order
    {
        // 1. Validate items
        $items = $this->validateItems($dto->items);

        // 2. Calculate totals
        $totals = $this->pricing->calculate($items);

        // 3. Allocate inventory
        $this->inventory->allocate($items);

        // 4. Create order
        $order = $this->orders->create([
            'tenant_id' => $dto->tenant_id,
            'items' => $items,
            'totals' => $totals,
        ]);

        // 5. Dispatch events
        $this->events->dispatch(new OrderCreated($order));

        return $order;
    }
}
```

---

## 4. Database Architecture

### 4.1 Multi-Tenant Strategy

**Approach:** Database-per-tenant with shared reference tables

```
┌─────────────────────────────────────────────────────────┐
│                    Shared Tables                         │
│  countries │ currencies │ shipping_providers             │
└─────────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────┐
│                  Tenant Databases                        │
│  ┌─────────────┐  ┌─────────────┐  ┌─────────────┐     │
│  │  Tenant A   │  │  Tenant B   │  │  Tenant C   │     │
│  │  Database   │  │  Database   │  │  Database   │     │
│  └─────────────┘  └─────────────┘  └─────────────┘     │
```

**Alternative (Schema-per-tenant):**
- Use PostgreSQL schemas: `tenant_a.products`, `tenant_b.products`
- Single database, schema isolation

### 4.2 Entity Relationship Diagram

```mermaid
erDiagram
    TENANT ||--o{ USER : has
    TENANT ||--o{ STORE : has
    TENANT ||--o{ WAREHOUSE : has
    TENANT ||--o{ PRODUCT : has
    
    USER ||--o{ ORDER : creates
    USER ||--o{ INVENTORY_ADJUSTMENT : makes
    
    STORE ||--o{ STORE_ORDER : receives
    STORE ||--o{ STORE_CONNECTION : has
    
    WAREHOUSE ||--o{ INVENTORY : holds
    WAREHOUSE ||--o{ SHIPPING_PROVIDER : uses
    
    PRODUCT ||--o{ PRODUCT_VARIANT : has
    PRODUCT ||--o{ PRODUCT_IMAGE : has
    PRODUCT }o--o{ STORE : listed_on
    
    PRODUCT_VARIANT ||--o{ INVENTORY : tracks
    PRODUCT_VARIANT ||--o{ ORDER_ITEM : ordered_in
    
    ORDER ||--o{ ORDER_ITEM : contains
    ORDER ||--o{ STORE_ORDER : mapped_to
    ORDER ||--o| SHIPPING_PROVIDER : ships_via
    
    INVENTORY ||--o{ INVENTORY_MOVEMENT : logs
```

---

## 5. Integration Architecture

### 5.1 OAuth Authorization Flow

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    OAUTH AUTHORIZATION FLOW (All Platforms)                      │
└─────────────────────────────────────────────────────────────────────────────┘

1. USER TRIGGERS CONNECTION
   ┌──────────────┐
   │User clicks    │
   │"Kết nối      │
   │ TikTok"      │
   └──────┬───────┘
          │
          ▼
2. FRONTEND OPENS POPUP WINDOW
   ┌────────────────────────────────────────────────────────┐
   │ window.open('/api/v1/tiktok/auth', 'oauth_popup')       │
   └──────┬─────────────────────────────────────────────────┘
          │
          ▼
3. BACKEND GENERATES AUTH URL
   ┌────────────────────────────────────────────────────────┐
   │ TikTok: https://partner.tiktokshop.com/tp/api/auth/open │
   │ Shopee: https://partner.shopeemobile.com/api/v2/shop/auth_partner │
   └──────┬─────────────────────────────────────────────────┘
          │
          ▼
4. PLATFORM SHOWS AUTHORIZATION PAGE
   ┌────────────────────────────────────────────────────────┐
   │ - User logs into platform account                      │
   │ - User reviews requested permissions                   │
   │ - User clicks "Authorize" / "Cho phép"                │
   └──────┬─────────────────────────────────────────────────┘
          │
          ▼
5. PLATFORM REDIRECTS TO BACKEND CALLBACK
   ┌────────────────────────────────────────────────────────┐
   │ GET /api/v1/tiktok/callback?code=XXX&state=YYY          │
   └──────┬─────────────────────────────────────────────────┘
          │
          ▼
6. BACKEND EXCHANGES CODE FOR TOKENS
   ┌────────────────────────────────────────────────────────┐
   │ POST /tp/api/auth/token/get                            │
   │ ← access_token, refresh_token, shop_id, seller_id       │
   │ ← Lưu vào store_connections table                     │
   └──────┬─────────────────────────────────────────────────┘
          │
          ▼
7. POPUP CLOSES + FRONTEND RELOADS
   ┌────────────────────────────────────────────────────────┐
   │ window.opener.location.reload()                          │
   │ Store list refreshed → thấy store đã kết nối           │
   └────────────────────────────────────────────────────────┘

⚠️  PREREQUISITES:
   - OAuth completed → THEN → Order sync works
   - OAuth completed → THEN → Product sync works
   - OAuth completed → THEN → SKU mapping works
   - OAuth completed → THEN → Inventory sync works
```

### 5.2 Multi-Account Architecture

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    MULTI-ACCOUNT SUPPORT                                          │
└─────────────────────────────────────────────────────────────────────────────┘

Tenant: "Cửa hàng ABC"
  │
  ├── TikTok Seller Account #1 (shop_id: 12345)
  │   └── Store Record #1
  │       └── store_connection: access_token_A
  │           ├── Sync orders: Đơn từ Shop A
  │           ├── Sync products: Sản phẩm Shop A
  │           └── SKU mappings: SKU nội bộ → SKU Shop A
  │
  ├── TikTok Seller Account #2 (shop_id: 67890)
  │   └── Store Record #2
  │       └── store_connection: access_token_B
  │           ├── Sync orders: Đơn từ Shop B
  │           ├── Sync products: Sản phẩm Shop B
  │           └── SKU mappings: SKU nội bộ → SKU Shop B
  │
  └── Shopee Account #1 (future)
      └── Store Record #3
          └── store_connection: access_token_C
              ├── Sync orders: Đơn từ Shopee
              └── SKU mappings: SKU nội bộ → SKU Shopee

→ Each account = 1 Store + 1 StoreConnection
→ Each connection has its own access_token
→ SKU mapping is per (variant_id, store_id)
```

### 5.3 External Platform Integration

```mermaid
flowchart LR
    subgraph Platform["E-Commerce Platforms"]
        T[TikTok]
        S[Shopee]
        L[Lazada]
    end

    subgraph IntegrationLayer["Integration Layer"]
        A[Adapter Interface]
        T1[TikTokAdapter]
        S1[ShopeeAdapter]
        L1[LazadaAdapter]
    end

    subgraph CoreServices["Core Services"]
        O[Order Sync]
        P[Product Sync]
        I[Inventory Sync]
    end

    T --> T1
    S --> S1
    L --> L1
    T1 --> A
    S1 --> A
    L1 --> A
    A --> O
    A --> P
    A --> I
```

### 5.2 Webhook Processing

```
┌─────────────────────────────────────────────────────────┐
│                  Webhook Flow                             │
├─────────────────────────────────────────────────────────┤
│                                                         │
│  Platform ──POST──> /api/webhooks/tiktok               │
│                          │                              │
│                          ▼                              │
│                   Signature Verify                      │
│                          │                              │
│                          ▼                              │
│                   Queue Job                             │
│                          │                              │
│                          ▼                              │
│              ┌──────────────────┐                       │
│              │ ProcessWebhook   │                       │
│              │     Job          │                       │
│              └──────────────────┘                       │
│                          │                              │
│         ┌────────────────┼────────────────┐           │
│         ▼                ▼                ▼             │
│   ┌───────────┐  ┌───────────┐  ┌───────────┐          │
│   │ Order     │  │ Product   │  │ Inventory │          │
│   │ Handler   │  │ Handler   │  │ Handler   │          │
│   └───────────┘  └───────────┘  └───────────┘          │
│                                                         │
└─────────────────────────────────────────────────────────┘
```

---

## 6. Security Architecture

### 6.1 Authentication Flow

```mermaid
sequenceDiagram
    participant User
    participant Frontend
    participant Backend
    participant SSO

    User->>Frontend: Login with SSO
    Frontend->>SSO: Redirect to Google/GitHub
    SSO->>User: Login Form
    User->>SSO: Enter credentials
    SSO->>Frontend: OAuth Code
    Frontend->>Backend: Exchange code for token
    Backend->>SSO: Validate code
    SSO->>Backend: Access Token
    Backend->>Backend: Create/Update user
    Backend->>Frontend: JWT + Refresh Token
    Frontend->>User: Login success
```

### 6.2 Multi-Tenant Isolation

```php
// Tenant Middleware
class TenantMiddleware
{
    public function handle($request, $next)
    {
        $user = $request->user();

        // Set tenant context
        TenantContext::setTenant($user->tenant);

        // Apply tenant scope to all queries
        DB::tenant($user->tenant);

        return $next($request);
    }
}

// Model with tenant scope
trait BelongsToTenant
{
    protected static function bootBelongsToTenant()
    {
        static::creating(function ($model) {
            $model->tenant_id = TenantContext::current()->id;
        });

        static::addGlobalScope('tenant', function ($query) {
            $query->where('tenant_id', TenantContext::current()->id);
        });
    }
}
```

---

## 7. Caching Strategy

### 7.1 Cache Layers

| Layer | Technology | Use Case | TTL |
|-------|------------|----------|-----|
| Application Cache | Redis | API responses, session | 5-15 min |
| Query Cache | PostgreSQL | Frequent queries | 1-5 min |
| CDN | CloudFront | Static assets | 24h |
| Browser Cache | Local | Static assets | 1 week |

### 7.2 Cache Invalidation Pattern

```php
// Cache with tags
Cache::tags(['products', 'tenant:' . $tenantId])->remember(
    'product:' . $productId,
    3600,
    fn() => Product::find($productId)
);

// Invalidate on update
Cache::tags(['products', 'tenant:' . $tenantId])->flush();
```

---

## 8. Queue Architecture

### 8.1 Job Processing

```
┌─────────────────────────────────────────────────────────┐
│                    Queue Architecture                    │
├─────────────────────────────────────────────────────────┤
│                                                         │
│  ┌────────────┐    ┌────────────┐    ┌────────────┐    │
│  │   Redis    │───>│  Laravel   │───>│  Workers   │    │
│  │   Queue    │    │   Queue    │    │  (Horizon) │    │
│  └────────────┘    └────────────┘    └────────────┘    │
│         ▲                                  │             │
│         │                                  ▼             │
│  ┌──────┴──────┐                   ┌────────────┐     │
│  │   HTTP      │                   │   Jobs     │     │
│  │   Request   │                   │            │     │
│  └────────────┘                   │ SyncOrders │     │
│                                  │ ProcessOrder│     │
│                                  │ SendEmail   │     │
│                                  └────────────┘     │
│                                                         │
└─────────────────────────────────────────────────────────┘
```

### 8.2 Job Types

| Job Type | Priority | Workers | Example |
|----------|----------|---------|---------|
| Critical | High | Dedicated | Payment processing |
| Sync | Medium | Pooled | Order sync from TikTok |
| Email | Low | Pooled | Order confirmation |
| Report | Low | Scheduled | Daily sales report |

---

## 9. Monitoring & Observability

### 9.1 Metrics Collection

```yaml
# Metrics to track:
# - Request latency (p50, p95, p99)
# - Error rate
# - Queue depth
# - Database connections
# - Cache hit rate
# - API calls to external services
```

### 9.2 Logging Strategy

```php
// Structured logging
Log::info('Order created', [
    'order_id' => $order->id,
    'tenant_id' => $tenant->id,
    'store_id' => $storeOrder->store_id,
    'amount' => $order->total,
    'processing_time_ms' => $stopwatch->elapsed(),
]);
```

---

## 10. Backup & Disaster Recovery

### 10.1 Backup Strategy

| Type | Frequency | Retention | Storage |
|------|-----------|-----------|---------|
| Database | Hourly | 24 hours | S3 |
| Database | Daily | 30 days | S3 Glacier |
| Database | Weekly | 12 weeks | S3 Glacier |
| Files | Daily | 30 days | S3 |
| Config | On deploy | 90 days | S3 |

### 10.2 Recovery Time Objective

- **RTO (Recovery Time Objective):** 4 hours
- **RPO (Recovery Point Objective):** 1 hour

---

**Document Version:** 1.0.0
**Last Updated:** 2026-05-07
