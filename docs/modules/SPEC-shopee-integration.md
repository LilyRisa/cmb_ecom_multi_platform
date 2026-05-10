# Module: Shopee Integration (Future)

## 1. Overview

Module tích hợp Shopee Seller Center API để đồng bộ đơn hàng, sản phẩm và tồn kho. Tương tự như TikTok, người dùng cần **ủy quyền (OAuth)** trước khi sử dụng.

> **Status:** Planned - Chưa triển khai

---

## 2. Prerequisites

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    SHOPEE INTEGRATION PREREQUISITES                            │
└─────────────────────────────────────────────────────────────────────────────┘

Như TikTok, Shopee cũng yêu cầu OAuth trước khi dùng:

BƯỚC 1: ỦY QUYỀN OAUTH
┌─────────────────────────────────────────────────────────────────────────────┐
│ 1. User click "Kết nối Shopee"                                            │
│ 2. Mở popup window → redirect đến Shopee authorization page             │
│ 3. User đăng nhập Shopee → Bấm "Cho phép"                             │
│ 4. Callback → lưu tokens vào store_connections                           │
│ 5. Popup đóng → frontend reload                                          │
└─────────────────────────────────────────────────────────────────────────────┘
                                   │
                                   ▼
BƯỚC 2: ĐỒNG BỘ (Sau OAuth)
┌─────────────────────────────────────────────────────────────────────────────┐
│  Sync orders, products, inventory từ Shopee                            │
└─────────────────────────────────────────────────────────────────────────────┘
                                   │
                                   ▼
BƯỚC 3: GHÉP NỐI SKU (Sau OAuth + Sync Products)
┌─────────────────────────────────────────────────────────────────────────────┐
│  Map SKU Shopee với SKU nội bộ                                           │
└─────────────────────────────────────────────────────────────────────────────┘
```

---

## 3. Shopee API Overview

### 3.1 API Credentials

| Field | Env Variable | Description |
|-------|---------------|-------------|
| Partner ID | SHOPEE_PARTNER_ID | Shopee Partner ID |
| Partner Key | SHOPEE_PARTNER_KEY | Shopee Partner Key |
| Redirect URI | SHOPEE_REDIRECT_URI | OAuth callback URL |

### 3.2 API Base URL

| Environment | Base URL |
|-------------|----------|
| Production | `https://partner.shopeemobile.com` |
| Sandbox | `https://partner-stable.shopeemobile.com` |

### 3.3 Key API Endpoints

| Endpoint | Purpose |
|----------|---------|
| `/api/v2/shop/auth_partner` | OAuth authorization |
| `/api/v2/shop/get_orders_detail` | Get order details |
| `/api/v2/product/get_item_list` | Get product list |
| `/api/v2/product/get_item_base_info` | Get product info |
| `/api/v2/product/get_availability` | Get inventory |

### 3.4 Shopee OAuth Flow

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    SHOPEE OAUTH FLOW                                            │
└─────────────────────────────────────────────────────────────────────────────┘

1. Generate signature + auth URL
   URL: https://partner.shopeemobile.com/api/v2/shop/auth_partner
   Params: partner_id, sign, timestamp, redirect

2. User redirected to Shopee login
   User logs in + authorizes

3. Shopee redirects to callback with code
   /shopee/callback?code=XXX&state=YYY

4. Backend exchanges code for access_token
   POST /api/v2/auth/token/get

5. Tokens stored in store_connections
```

---

## 4. Features

### 4.1 Order Sync

| Feature | Description | OAuth Required |
|---------|-------------|----------------|
| Fetch Orders | Poll đơn hàng mới | Yes |
| Order Details | Sync đầy đủ thông tin | Yes |
| Status Updates | Track thay đổi trạng thái | Yes |
| Order Items | Sync items với variants | Yes |

### 4.2 Product Sync

| Feature | Description | OAuth Required |
|---------|-------------|----------------|
| Product List | Sync danh mục sản phẩm | Yes |
| Product Details | Thông tin chi tiết sản phẩm | Yes |
| Images | Hình ảnh sản phẩm | Yes |
| SKU Mapping | Ghép nối SKU | Yes |

### 4.3 Inventory Sync

| Feature | Description | OAuth Required |
|---------|-------------|----------------|
| Fetch Inventory | Lấy tồn kho hiện tại | Yes |
| Update Stock | Push tồn kho lên Shopee | Yes |

### 4.4 Webhook Support

| Event | Description |
|-------|-------------|
| Order status change | Webhook from Shopee |
| Product update | Webhook from Shopee |

---

## 5. Service Structure

### 5.1 ShopeeOAuthService

```php
class ShopeeOAuthService
{
    // Sinh OAuth URL cho Shopee
    public function getAuthorizationUrl(?string $state = null): string;

    // Exchange code lấy tokens
    public function exchangeCodeForTokens(string $code, ?string $state = null): ?array;

    // Refresh token
    public function refreshAccessToken(string $refreshToken): ?array;

    // Revoke token
    public function revokeToken(string $accessToken): bool;
}
```

### 5.2 ShopeeApiClient

```php
class ShopeeApiClient
{
    // Generate Shopee signature
    public function generateSignature(string $path, array $params): string;

    // GET request
    public function get(string $path, array $params = []): ?array;

    // POST request
    public function post(string $path, array $params = [], ?array $body = null): ?array;

    // Lấy danh sách đơn hàng
    public function getOrders(array $params = []): array;

    // Lấy chi tiết đơn hàng
    public function getOrderDetails(string $orderId): array;

    // Lấy danh sách sản phẩm
    public function getProducts(array $params = []): array;

    // Cập nhật tồn kho
    public function updateInventory(array $inventoryItems): bool;
}
```

### 5.3 ShopeeStoreAdapter

```php
class ShopeeStoreAdapter implements StoreAdapterInterface
{
    public function setStore(Store $store): self;
    public function isConnected(): bool;
    public function refreshToken(): bool;
    public function testConnection(): bool;
    public function getActiveShops(): array;
    public function getSyncStatus(): array;
    public function disconnect(): bool;
    public function getPlatform(): string;
}
```

---

## 6. Rate Limiting

| Endpoint | Limit |
|----------|-------|
| General API | 1000 requests/minute |
| Order APIs | 500 requests/minute |
| Product APIs | 200 requests/minute |

---

## 7. API Endpoints

### 7.1 OAuth Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| `GET` | `/shopee/auth` | Sinh OAuth URL |
| `GET` | `/shopee/callback` | OAuth callback |
| `POST` | `/shopee/refresh/{store}` | Refresh token |
| `POST` | `/shopee/disconnect/{store}` | Ngắt kết nối |

### 7.2 Sync Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| `GET` | `/shopee/status/{store}` | Sync status |
| `POST` | `/shopee/sync/{store}` | Trigger sync |
| `POST` | `/shopee/test/{store}` | Test connection |
| `GET` | `/shopee/shops/{store}` | List shops |

---

## 8. Difference from TikTok

| Aspect | TikTok | Shopee |
|--------|--------|--------|
| API Type | Partner API v2 | Partner API v2 |
| OAuth | Partner OAuth | Partner OAuth |
| Rate Limit | 500/min | 1000/min |
| Product Format | Different | Different |
| Order Status | Different mapping | Different mapping |
| Multi-Account | Yes | Yes |

---

## 9. Implementation Plan

```
Phase 1: OAuth & Connection
├── Create ShopeeOAuthService
├── Create ShopeeApiClient
├── Create ShopeeStoreAdapter
└── Create ShopeeController

Phase 2: Order Sync
├── Implement order fetch
├── Map order statuses
└── Create order in database

Phase 3: Product Sync
├── Implement product fetch
├── SKU mapping UI
└── Product mapping service

Phase 4: Inventory Sync
├── Fetch inventory from Shopee
├── Push inventory to Shopee
└── Bidirectional sync
```

---

## 10. Acceptance Criteria (Future)

- [ ] OAuth authentication với Shopee (popup)
- [ ] Fetch orders từ Shopee
- [ ] Create local orders từ Shopee
- [ ] Fetch products từ Shopee
- [ ] SKU mapping cho Shopee
- [ ] Push inventory lên Shopee
- [ ] Handle webhook events
- [ ] Multi-account support

---

**Document Version:** 0.1.0
**Last Updated:** 2026-05-08
**Status:** Planned (Not Implemented)
