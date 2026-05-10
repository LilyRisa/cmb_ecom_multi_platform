# Module: TikTok Seller Integration

## 1. Overview

Module tích hợp TikTok Seller Center API (TikTok Shop Partner API) để đồng bộ đơn hàng, sản phẩm và tồn kho. Người dùng có tài khoản TikTok Seller cần **ủy quyền (OAuth)** trước khi sử dụng các tính năng tích hợp.

---

## 2. Luồng Ủy quyền (OAuth Flow)

### 2.1 Điều kiện tiên quyết

> **QUAN TRỌNG:** Người dùng phải ủy quyền cho ứng dụng thông qua TikTok trước khi có thể sử dụng bất kỳ tính năng nào (đồng bộ đơn hàng, ghép nối SKU, v.v.)

- Người dùng có tài khoản TikTok Seller đã đăng ký
- Ứng dụng đã được TikTok phê duyệt (hoặc đang sandbox)
- Người dùng đã cấp quyền truy cập cho ứng dụng

### 2.2 Luồng OAuth Chi tiết

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    TIKTOK OAUTH AUTHORIZATION FLOW                           │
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
   ┌──────────────────────────────────────────────────┐
   │ Mở cửa sổ mới (popup) trỏ đến backend OAuth URL │
   │ Window: GET /api/v1/tiktok/auth                   │
   └──────┬───────────────────────────────────────────┘
          │
          ▼
3. BACKEND GENERATES AUTH URL (TikTok Partner API)
   ┌──────────────────────────────────────────────────┐
   │ URL: https://partner.tiktokshop.com/tp/api/auth/open
   │ Params: app_key, redirect_uri, state, response_type │
   └──────┬───────────────────────────────────────────┘
          │
          ▼
4. TIKTOK SHOWS AUTHORIZATION PAGE
   ┌──────────────────────────────────────────────────┐
   │ - User đăng nhập TikTok                         │
   │ - User xem/quản lý quyền truy cập              │
   │ - User bấm "Cho phép" (Authorize)               │
   └──────┬───────────────────────────────────────────┘
          │
          ▼
5. TIKTOK REDIRECTS TO BACKEND CALLBACK
   ┌──────────────────────────────────────────────────┐
   │ GET /api/v1/tiktok/callback?code=XXX&state=YYY  │
   └──────┬───────────────────────────────────────────┘
          │
          ▼
6. BACKEND EXCHANGES CODE FOR TOKENS
   ┌──────────────────────────────────────────────────┐
   │ POST /tp/api/auth/token/get                     │
   │   app_key, app_secret, auth_code, grant_type    │
   │ ← Returns: access_token, refresh_token,         │
   │          seller_id, shop_id, shop_name         │
   └──────┬───────────────────────────────────────────┘
          │
          ▼
7. TOKENS STORED IN DATABASE (store_connections)
   ┌──────────────────────────────────────────────────┐
   │ access_token: Mã truy cập API                   │
   │ refresh_token: Mã làm mới (hết hạn sau 1 ngày) │
   │ shop_id: ID cửa hàng trên TikTok                │
   │ seller_id: ID người bán                         │
   └──────┬───────────────────────────────────────────┘
          │
          ▼
8. POPUP CLOSES + FRONTEND REFRESHES STORE LIST
   ┌──────────────────────────────────────────────────┐
   │ window.opener.location.reload()                  │
   │ Frontend hiển thị cửa hàng đã kết nối          │
   └──────────────────────────────────────────────────┘
```

### 2.3 Màn hình ủy quyền TikTok

Trên trang TikTok, người dùng sẽ thấy:
- Tên ứng dụng (app_name)
- Các quyền ứng dụng yêu cầu:
  - Xem thông tin cửa hàng
  - Xem và quản lý đơn hàng
  - Xem thông tin sản phẩm
  - Cập nhật tồn kho
- Nút "Authorize" / "Cho phép"

### 2.4 Multi-Account (Nhiều tài khoản Seller)

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    MULTI-ACCOUNT SUPPORT                                    │
└─────────────────────────────────────────────────────────────────────────────┘

Một người dùng tenant có thể kết nối NHIỀU tài khoản TikTok Seller:

USER (Tenant)
  │
  ├── Store Record #1 ──── Connection: TikTok Seller A (shop_id: 12345)
  │                          - access_token: xxx
  │                          - shop_name: "Cửa hàng A"
  │
  ├── Store Record #2 ──── Connection: TikTok Seller B (shop_id: 67890)
  │                          - access_token: yyy
  │                          - shop_name: "Cửa hàng B"
  │
  └── Store Record #3 ──── Connection: TikTok Seller C (shop_id: 11111)
                              - access_token: zzz
                              - shop_name: "Cửa hàng C"

→ Mỗi store connection có access_token RIÊNG
→ Mỗi lần sync chạy trên từng store riêng biệt
→ Ghép nối SKU: theo từng store (vì mỗi seller có SKU riêng)
```

---

## 3. TikTok API Overview

### 3.1 API Version & Base URLs

| Environment | Base URL | Mô tả |
|-------------|----------|--------|
| **Production** | `https://open-api.tiktokglobalshop.com` | API thực tế |
| **Sandbox** | `https://open-api-sandbox.tiktokglobalshop.com` | API test |
| **Auth URL** | `https://partner.tiktokshop.com/tp/api/auth/open` | OAuth authorize |
| **Token URL** | `https://partner.tiktokshop.com/tp/api/auth/token/get` | Token exchange |

### 3.2 Key API Endpoints

| Endpoint | Purpose | Auth |
|----------|---------|------|
| `GET /order/202309/orders` | Lấy danh sách đơn hàng | access_token + signature |
| `GET /order/202309/orders/detail` | Lấy chi tiết đơn hàng | access_token + signature |
| `GET /product/202309/products` | Lấy danh sách sản phẩm | access_token + signature |
| `GET /inventory/202309/items/search` | Lấy tồn kho | access_token + signature |
| `POST /inventory/202309/items/update` | Cập nhật tồn kho | access_token + signature |

### 3.3 Signature Algorithm

TikTok Partner API yêu cầu HMAC-SHA256 signature trên mỗi request:

```
sign = HMAC-SHA256(
    app_secret +
    HTTP_METHOD +
    PATH +
    SORTED_QUERY_PARAMS +
    BODY_JSON +
    app_secret
)
```

Params bắt buộc: `app_key`, `timestamp`, `sign`, `access_token`

---

## 4. Integration Features

### 4.1 Order Sync

| Feature | Description |
|---------|-------------|
| Fetch Orders | Poll đơn hàng mới theo thời gian |
| Order Details | Sync đầy đủ thông tin đơn |
| Status Updates | Track thay đổi trạng thái đơn |
| Order Items | Sync items với variants |
| Multi-Account Sync | Đồng bộ đơn từ NHIỀU tài khoản TikTok |

### 4.2 Product Sync

| Feature | Description |
|---------|-------------|
| Product List | Sync danh mục sản phẩm |
| Product Details | Thông tin chi tiết sản phẩm |
| Images | Hình ảnh sản phẩm |
| Variants | Thông tin biến thể |
| SKU Mapping | Ghép nối SKU sau khi đã ủy quyền |

### 4.3 Inventory Sync

| Feature | Description |
|---------|-------------|
| Fetch Inventory | Lấy tồn kho hiện tại |
| Update Stock | Push tồn kho lên TikTok |
| Low Stock Alert | Sync items sắp hết hàng |

### 4.4 Webhook Support

| Event | Description |
|-------|-------------|
| `order.created` | Đơn hàng mới |
| `order.status_changed` | Trạng thái đơn thay đổi |
| `order.cancelled` | Đơn bị hủy |
| `product.updated` | Sản phẩm được cập nhật |

---

## 5. Service Structure

### 5.1 TikTokOAuthService

Xử lý OAuth flow: tạo auth URL, exchange code lấy token, refresh token.

```php
class TikTokOAuthService
{
    // Sinh URL ủy quyền TikTok (mở popup từ frontend)
    public function getAuthorizationUrl(?string $state = null, ?int $storeId = null): string;

    // Exchange authorization code lấy tokens
    public function exchangeCodeForTokens(string $code, ?string $state = null): ?array;

    // Refresh access token khi hết hạn
    public function refreshAccessToken(string $refreshToken): ?array;

    // Thu hồi token khi user ngắt kết nối
    public function revokeToken(string $accessToken): bool;

    // Tạo/cập nhật store connection sau khi OAuth thành công
    public function createConnection(Store $store, array $tokens, ...): ?StoreConnection;
}
```

### 5.2 TikTokApiClient

Client gọi TikTok Partner API với signature và retry logic.

```php
class TikTokApiClient
{
    // HMAC-SHA256 signature
    public function generateSignature(string $method, string $path, array $params, ?array $body): string;

    // GET request với signature
    public function get(string $path, array $params = []): ?array;

    // POST request với signature
    public function post(string $path, array $params = [], ?array $body = null): ?array;

    // Lấy danh sách shops của tài khoản
    public function getActiveShops(): array;

    // Lấy danh sách đơn hàng (pagination)
    public function getOrders(array $params = []): array;

    // Lấy chi tiết đơn hàng
    public function getOrderDetails(array $orderIds): array;

    // Lấy danh sách sản phẩm
    public function getProducts(array $params = []): array;

    // Cập nhật tồn kho
    public function updateInventory(array $inventoryItems): bool;
}
```

### 5.3 TikTokStoreAdapter

Adapter interface cho store, wrap OAuth + API client.

```php
class TikTokStoreAdapter implements StoreAdapterInterface
{
    // Thiết lập store (load connection từ DB)
    public function setStore(Store $store): self;

    // Kiểm tra đã kết nối OAuth chưa
    public function isConnected(): bool;

    // Refresh token tự động
    public function refreshToken(): bool;

    // Test kết nối
    public function testConnection(): bool;

    // Lấy danh sách shops của tài khoản
    public function getActiveShops(): array;

    // Lấy trạng thái sync
    public function getSyncStatus(): array;

    // Ngắt kết nối
    public function disconnect(): bool;
}
```

---

## 6. Sync Orchestrator

### 6.1 Sync Job Flow

```
┌─────────────────────────────────────────────────────────────────┐
│                 SYNC JOB FLOW (Prerequisites)                    │
└─────────────────────────────────────────────────────────────────┘

BƯỚC 0: KIỂM TRA ỦY QUYỀN (OAuth)
┌─────────────────────────────────────────────────────────────────┐
│  1. Store đã được kết nối TikTok? (isConnected)                │
│  2. Access token còn hạn? (expires_at > now)                   │
│  3. Nếu token sắp hết hạn → refresh trước                     │
│  4. Nếu chưa kết nối → bỏ qua, không sync                      │
└─────────────────────────────────────────────────────────────────┘
                              │
                              ▼
BƯỚC 1: SYNC ORDERS
┌─────────────────────────────────────────────────────────────────┐
│  1. Dispatch SyncTikTokOrders Job                               │
│  2. Lấy đơn từ TikTok (getOrders)                              │
│  3. Map SKU đơn hàng với SKU nội bộ (qua product_mapping)       │
│  4. Tạo/cập nhật đơn trong database                            │
│  5. Cập nhật order_status                                       │
│  6. Log sync results                                           │
└─────────────────────────────────────────────────────────────────┘
                              │
                              ▼
BƯỚC 2: SYNC PRODUCTS + SKU MAPPING
┌─────────────────────────────────────────────────────────────────┐
│  1. Dispatch SyncTikTokProducts Job                            │
│  2. Lấy sản phẩm từ TikTok (getProducts)                      │
│  3. Ghép nối SKU (product_platform_mappings)                    │
│     - exact_sku: SKU trùng khớp                                │
│     - manual: User tự map                                       │
│  4. Tạo/cập nhật sản phẩm trong database                      │
│  5. Cập nhật platform_sku, platform_variant_id                │
└─────────────────────────────────────────────────────────────────┘
                              │
                              ▼
BƯỚC 3: SYNC INVENTORY
┌─────────────────────────────────────────────────────────────────┐
│  1. Dispatch SyncTikTokInventory Job                            │
│  2. Qua mapping → lấy SKU nội bộ tương ứng                    │
│  3. Cập nhật tồn kho nội bộ từ TikTok                         │
│  4. Hoặc push tồn kho nội bộ lên TikTok (tùy setting)         │
└─────────────────────────────────────────────────────────────────┘
```

### 6.2 Conflict Resolution

| Scenario | Resolution |
|----------|------------|
| Đơn đã tồn tại (theo external_order_id) | Cập nhật với dữ liệu mới nhất từ TikTok |
| Sản phẩm chưa map | Đánh dấu unmapped, chờ user map thủ công |
| Tồn kho mismatch | Dùng TikTok làm source of truth (configurable) |
| Webhook + Poll conflict | Webhook ưu tiên |
| Chưa ủy quyền | Không sync, hiển thị "Cần kết nối" |

---

## 7. Webhook Handling

### 7.1 Webhook Controller

```php
class TikTokWebhookController extends Controller
{
    // Verify signature + handle event
    public function handle(Request $request);

    // Webhook verification challenge
    public function verify(Request $request);
}
```

### 7.2 Event Processing

```php
class ProcessTikTokWebhook implements ShouldQueue
{
    // Xử lý theo event type:
    // - order.created: Tạo đơn mới
    // - order.status_changed: Cập nhật trạng thái
    // - order.cancelled: Hủy đơn
    // - product.updated: Cập nhật sản phẩm
}
```

---

## 8. Rate Limiting

| Endpoint | Limit | Window |
|----------|-------|--------|
| `/order/202309/orders` | 100 | per minute |
| `/order/202309/orders/detail` | 500 | per minute |
| `/product/202309/products` | 50 | per minute |
| `/inventory/202309/items/update` | 100 | per minute |

---

## 9. Error Handling

### 9.1 Retry Strategy

```php
public int $tries = 3;
public int $backoff = 60; // seconds

public function failed(Throwable $exception): void
{
    Log::error('TikTok sync failed', [
        'store_id' => $this->store->id,
        'error' => $exception->getMessage()
    ]);
}
```

### 9.2 Error Codes

| Code | Description | Action |
|------|-------------|--------|
| 0 | Thành công | - |
| 10013 | Invalid access token | Refresh token |
| 10014 | Token expired | Refresh token |
| 40101 | Rate limited | Retry after delay |
| 50000 | Server error | Retry later |

---

## 10. API Endpoints

### 10.1 TikTok OAuth Endpoints

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| `GET` | `/tiktok/auth` | Sinh OAuth URL (popup cho frontend) | User |
| `GET` | `/tiktok/callback` | OAuth callback từ TikTok | None |
| `GET` | `/tiktok/shops/{store}` | Lấy danh sách shops đã ủy quyền | User |
| `POST` | `/tiktok/refresh/{store}` | Refresh access token | User |
| `POST` | `/tiktok/disconnect/{store}` | Ngắt kết nối TikTok | User |

### 10.2 TikTok Sync Endpoints

| Method | Endpoint | Description | Prerequisite |
|--------|----------|-------------|--------------|
| `GET` | `/tiktok/status/{store}` | Lấy trạng thái sync | OAuth required |
| `POST` | `/tiktok/sync/{store}` | Trigger manual sync | OAuth required |
| `POST` | `/tiktok/test/{store}` | Test kết nối | OAuth required |

### 10.3 Webhook Endpoints (Public)

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| `POST` | `/webhooks/tiktok` | TikTok webhook receiver | Signature |
| `GET` | `/webhooks/tiktok/verify` | Webhook verification | Signature |

---

## 11. Frontend Integration

### 11.1 Kết nối TikTok (Popup Flow)

```typescript
// 1. User click "Kết nối TikTok"
const handleConnectTikTok = async () => {
  // 2. Gọi API lấy auth URL
  const { data } = await tiktokApi.auth(storeId);

  // 3. Mở popup window
  const popup = window.open(
    data.auth_url,
    'tiktok_auth',
    'width=600,height=700,scrollbars=yes'
  );

  // 4. Đợi popup đóng (sau khi callback xử lý xong)
  const timer = setInterval(() => {
    if (popup?.closed) {
      clearInterval(timer);
      // 5. Refresh danh sách stores
      refetchStores();
    }
  }, 500);
};

// 6. Popup sẽ tự đóng sau khi OAuth hoàn tất
//    Backend callback redirect về redirect_uri với code
//    → Backend exchange code → lưu tokens → close popup
```

### 11.2 Kiểm tra trạng thái kết nối

```typescript
// Chỉ sync khi đã ủy quyền
const syncStatus = await tiktokApi.syncStatus(storeId);

if (!syncStatus.connected) {
  // Hiển thị: "Cần kết nối TikTok để sử dụng tính năng này"
}
```

### 11.3 Sync Orders (Sau khi OAuth)

```typescript
// Chỉ gọi sync khi đã ủy quyền
const isConnected = await tiktokApi.testConnection(storeId);
if (isConnected) {
  await tiktokApi.sync(storeId, 'orders');
}
```

---

## 12. Acceptance Criteria

### OAuth & Connection
- [x] OAuth authentication với TikTok (popup window)
- [x] Exchange authorization code lấy tokens
- [x] Lưu tokens trong store_connections table
- [x] Refresh token khi hết hạn
- [x] Revoke token khi ngắt kết nối
- [x] Test connection (health check)

### Multi-Account
- [x] Một tenant có thể kết nối nhiều TikTok seller accounts
- [x] Mỗi store connection có tokens riêng
- [x] Sync độc lập cho từng seller account

### Order Sync (Sau OAuth)
- [x] Fetch orders từ TikTok
- [x] Create local orders từ TikTok data
- [x] Sync order status updates
- [x] Handle webhook events

### Product & SKU Mapping (Sau OAuth)
- [ ] Fetch products từ TikTok
- [ ] Create/update local products
- [ ] SKU mapping (ghép nối SKU sau khi OAuth)
- [ ] Manual SKU mapping by user

### Inventory Sync (Sau OAuth)
- [x] Push inventory lên TikTok
- [x] Retry failed syncs
- [x] Rate limit handling

---

## 13. Prerequisites Summary

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    PREREQUISITES BEFORE EACH FEATURE                        │
└─────────────────────────────────────────────────────────────────────────────┘

┌──────────────────────────────────────────┐
│  KẾT NỐI TIKTOK (OAuth)                  │  ← BẮT BUỘC trước tiên
│  ✅ Bước 0: Ủy quyền với TikTok         │
│  ✅ Lưu tokens vào database              │
│  ✅ Có thể kết nối nhiều tài khoản      │
└──────────────────────────────────────────┘
                    │
                    ▼
┌──────────────────────────────────────────┐
│  ĐỒNG BỘ ĐƠN HÀNG                        │  ← Cần OAuth
│  ⚠️ Phải có access_token hợp lệ         │
│  ⚠️ Token hết hạn → refresh tự động     │
└──────────────────────────────────────────┘
                    │
                    ▼
┌──────────────────────────────────────────┐
│  GHÉP NỐI SKU (Product Mapping)          │  ← Cần OAuth + đã sync sản phẩm
│  ⚠️ Lấy SKU từ TikTok (cần OAuth)       │
│  ⚠️ Map với SKU nội bộ                  │
└──────────────────────────────────────────┘
                    │
                    ▼
┌──────────────────────────────────────────┐
│  ĐỒNG BỘ TỒN KHO                          │  ← Cần OAuth + đã ghép nối SKU
│  ⚠️ Cần mapping để biết SKU nội bộ      │
│  ⚠️ Push tồn kho lên TikTok             │
└──────────────────────────────────────────┘
```

---

**Document Version:** 1.1.0
**Last Updated:** 2026-05-08
