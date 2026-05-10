# Module: Store Connection & Management

## 1. Overview

Module quản lý kết nối và vận hành các cửa hàng trên các sàn thương mại điện tử (TikTok Shop, Shopee, Lazada, v.v.). Người dùng cần **ủy quyền (OAuth)** với mỗi sàn trước khi sử dụng tính năng đồng bộ.

Mỗi tenant có thể kết nối **nhiều tài khoản seller** trên cùng một sàn (VD: 3 tài khoản TikTok Seller khác nhau).

---

## 2. Supported Platforms

| Platform | Status | OAuth Required | Multi-Account |
|----------|--------|----------------|---------------|
| TikTok Seller | Phase 1 | **Yes - Bắt buộc** | **Yes** |
| Shopee | Future | Yes | Yes |
| Lazada | Future | Yes | Yes |
| Manual | Available | No | N/A |

---

## 3. Features

### 3.1 Store Connection

| Feature | Description |
|---------|-------------|
| OAuth Connect | Kết nối qua OAuth (mở popup window) |
| Token Management | Lưu và làm mới tokens |
| Connection Status | Online/Offline indicator |
| Reconnect | Xử lý token hết hạn |
| **Multi-Account** | Kết nối nhiều tài khoản seller |

### 3.2 Store Management

| Feature | Description |
|---------|-------------|
| Store Profile | Xem/sửa thông tin cửa hàng |
| Sync Settings | Cấu hình sync behavior |
| Enable/Disable | Tạm dừng sync |
| Delete Connection | Gỡ kết nối cửa hàng |

---

## 4. Connection Flow

### 4.1 Luồng kết nối OAuth (Popup Window)

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    OAUTH CONNECTION FLOW (Popup Window)                         │
└─────────────────────────────────────────────────────────────────────────────┘

1. USER CLICKS "KẾT NỐI TIKTOK"
   ┌──────────────┐
   │ User click   │
   │ button       │
   └──────┬───────┘
          │
          ▼
2. FRONTEND → API: Get Auth URL
   ┌──────────────────────────────────────────────────┐
   │ GET /tiktok/auth?store_id=123                      │
   │ ← Returns: { auth_url: "...", state: "abc123" }    │
   └──────┬───────────────────────────────────────────┘
          │
          ▼
3. FRONTEND OPENS POPUP WINDOW
   ┌──────────────────────────────────────────────────┐
   │ window.open(auth_url, "tiktok_auth", "600x700")   │
   │                                                     │
   │ Cửa sổ mới hiển thị trang đăng nhập TikTok      │
   └──────┬───────────────────────────────────────────┘
          │
          ▼
4. USER LOGS IN & AUTHORIZES ON TIKTOK PAGE
   ┌──────────────────────────────────────────────────┐
   │ - Nhập email/password TikTok                     │
   │ - Xem quyền ứng dụng yêu cầu                   │
   │ - Bấm "Cho phép" (Authorize)                     │
   └──────┬───────────────────────────────────────────┘
          │
          ▼
5. TIKTOK REDIRECTS TO BACKEND CALLBACK
   ┌──────────────────────────────────────────────────┐
   │ GET /tiktok/callback?code=XXX&state=abc123       │
   │                                                     │
   │ Backend:                                           │
   │ - Verify state                                     │
   │ - Exchange code → tokens                         │
   │ - Save to store_connections                       │
   │ - Return success → close popup                    │
   └──────┬───────────────────────────────────────────┘
          │
          ▼
6. POPUP CLOSES & PARENT RELOADS
   ┌──────────────────────────────────────────────────┐
   │ window.opener.location.reload()                   │
   │                                                     │
   │ Parent window refreshes → thấy store đã kết nối   │
   └──────────────────────────────────────────────────┘
```

### 4.2 Multi-Account Connection

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    MULTI-ACCOUNT CONNECTION                                    │
└─────────────────────────────────────────────────────────────────────────────┘

Tenant: "Cửa hàng ABC"
  │
  ├── Connect TikTok Account #1
  │   └── OAuth Popup #1 → Shop A (shop_id: 12345)
  │       └── Store #1: "Cửa hàng A" - Connected ✅
  │
  ├── Connect TikTok Account #2
  │   └── OAuth Popup #2 → Shop B (shop_id: 67890)
  │       └── Store #2: "Cửa hàng B" - Connected ✅
  │
  └── Connect TikTok Account #3
      └── OAuth Popup #3 → Shop C (shop_id: 11111)
          └── Store #3: "Cửa hàng C" - Connected ✅

→ Mỗi account = 1 Store record = 1 connection record
→ Sync orders/products/inventory độc lập cho từng account
→ SKU mapping riêng cho từng seller account
```

### 4.3 Token Refresh Flow

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    TOKEN REFRESH FLOW                                           │
└─────────────────────────────────────────────────────────────────────────────┘

API Request ───▶ TikTok API
                      │
                      ▼
              ┌──────────────┐
              │ 401 Unauthorized │
              │ (Token expired)  │
              └──────┬───────┘
                     │
                     ▼
            Refresh token automatically
            (TikTokOAuthService / TikTokStoreAdapter)
                     │
                     ▼
              Update database
              (new access_token + new expires_at)
                     │
                     ▼
              Retry original request
```

---

## 5. Store Service

### 5.1 Core Methods

```php
class StoreService
{
    // Khởi tạo OAuth connection → trả về auth URL cho frontend
    public function initiateConnection(string $type): array;

    // Hoàn tất OAuth connection (backend callback)
    public function completeConnection(
        string $type,
        string $code,
        string $state
    ): Store;

    // Làm mới tokens
    public function refreshTokens(Store $store): void;

    // Kiểm tra sức khỏe kết nối
    public function healthCheck(Store $store): bool;

    // Ngắt kết nối
    public function disconnect(Store $store): void;

    // Lấy danh sách shops đã ủy quyền
    public function getAuthorizedShops(Store $store): array;
}
```

### 5.2 Store Adapter Interface

Adapter pattern để thống nhất giao diện cho mọi platform:

```php
interface StoreAdapterInterface
{
    // Kiểm tra đã kết nối OAuth chưa
    public function isConnected(): bool;

    // Làm mới token
    public function refreshToken(): bool;

    // Test kết nối
    public function testConnection(): bool;

    // Lấy trạng thái sync
    public function getSyncStatus(): array;

    // Lấy danh sách shops
    public function getActiveShops(): array;

    // Ngắt kết nối
    public function disconnect(): bool;

    // Lấy platform identifier
    public function getPlatform(): string;
}
```

---

## 6. Store Model

```php
class Store extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'name', 'type', 'external_id',
        'credentials', 'settings',
        'is_active', 'last_sync_at'
    ];

    protected $casts = [
        'credentials' => 'encrypted:array',
        'settings' => 'array',
    ];

    // Store types
    public const TYPES = ['tiktok', 'shopee', 'lazada', 'manual'];

    // Relationships
    public function storeConnections(): HasMany;
    public function orders(): HasMany;
    public function productListings(): HasMany;
}
```

### 6.1 StoreConnection Model (OAuth Tokens)

```php
class StoreConnection extends Model
{
    protected $fillable = [
        'store_id',
        'platform',           // 'tiktok', 'shopee'
        'status',              // 'active', 'inactive', 'expired', 'disconnected'
        'access_token',        // Encrypted
        'refresh_token',      // Encrypted
        'expires_at',         // Token expiration
        'last_sync_at',
        'metadata',           // shop_id, seller_id, shop_name, etc.
    ];

    protected $casts = [
        'metadata' => 'array',
        'expires_at' => 'datetime',
        'last_sync_at' => 'datetime',
    ];
}
```

---

## 7. Sync Configuration

```json
{
    "sync_orders": true,
    "sync_interval_minutes": 5,
    "sync_products": true,
    "sync_inventory": true,
    "inventory_sync_interval_minutes": 15,
    "auto_confirm_orders": false,
    "low_stock_threshold": 10,
    "order_sync_start_date": "2026-01-01",
    "inventory_direction": "push_to_platform",
    "price_sync_enabled": false
}
```

---

## 8. API Endpoints

### 8.1 Store Management

| Method | Endpoint | Description | OAuth |
|--------|----------|-------------|-------|
| `GET` | `/stores` | Danh sách stores | User |
| `POST` | `/stores` | Tạo store record | User |
| `GET` | `/stores/{id}` | Chi tiết store | User |
| `PUT` | `/stores/{id}` | Cập nhật store | User |
| `DELETE` | `/stores/{id}` | Xóa store | User |

### 8.2 Connection (OAuth)

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| `GET` | `/tiktok/auth` | Sinh OAuth URL (popup) | User |
| `GET` | `/tiktok/callback` | OAuth callback | None |
| `GET` | `/stores/{id}/status` | Connection status | User |
| `POST` | `/stores/{id}/refresh` | Refresh tokens | User |
| `POST` | `/stores/{id}/disconnect` | Ngắt kết nối | User |

### 8.3 Sync

| Method | Endpoint | Description | OAuth Required |
|--------|----------|-------------|----------------|
| `GET` | `/tiktok/shops/{store}` | Danh sách shops đã ủy quyền | Yes |
| `GET` | `/tiktok/status/{store}` | Sync status | Yes |
| `POST` | `/tiktok/sync/{store}` | Trigger manual sync | Yes |
| `POST` | `/tiktok/test/{store}` | Test kết nối | Yes |

---

## 9. Connection Status States

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    CONNECTION STATUS LIFECYCLE                                │
└─────────────────────────────────────────────────────────────────────────────┘

┌─────────────┐     ┌─────────────┐     ┌─────────────┐
│  NOT_       │────▶│  CONNECTED  │────▶│  ACTIVE     │
│  CONNECTED  │     │  (OAuth OK) │     │  (Syncing)  │
└─────────────┘     └──────┬──────┘     └──────┬──────┘
                           │                    │
                           │ Token hết hạn      │ Sync error
                           ▼                    ▼
                    ┌─────────────┐     ┌─────────────┐
                    │  EXPIRED    │     │   ERROR     │
                    │  (Need      │     │  (Retry)    │
                    │   refresh)  │     └─────────────┘
                    └──────┬──────┘
                           │ Refresh thành công
                           ▼
                    ┌─────────────┐
                    │  CONNECTED  │
                    │  (Token OK) │
                    └─────────────┘
```

| Status | Description | Actions Available |
|--------|-------------|-------------------|
| `not_connected` | Chưa OAuth | "Kết nối" (mở popup) |
| `connected` | OAuth OK, chưa sync | Test, Sync |
| `active` | Đang sync | Test, Sync, Disconnect |
| `expired` | Token hết hạn | Auto refresh hoặc reconnect |
| `error` | Lỗi kết nối | Xem lỗi, reconnect |
| `disconnected` | Đã ngắt kết nối | "Kết nối lại" |

---

## 10. Prerequisites per Feature

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    FEATURE PREREQUISITES                                       │
└─────────────────────────────────────────────────────────────────────────────┘

                        ┌─────────────────────────┐
                        │  KẾT NỐI OAUTH          │  ← Bắt buộc
                        │  (Connect TikTok)       │
                        │  Popup → Authorize      │
                        └───────────┬─────────────┘
                                    │
                                    ▼
            ┌───────────────────────┼───────────────────────┐
            │                       │                       │
            ▼                       ▼                       ▼
┌───────────────────────┐ ┌───────────────────────┐ ┌───────────────────────┐
│  ĐỒNG BỘ ĐƠN HÀNG    │ │  ĐỒNG BỘ SẢN PHẨM   │ │  ĐỒNG BỘ TỒN KHO    │
│  (Order Sync)         │ │  (Product Sync)       │ │  (Inventory Sync)    │
│  ⚠️ Cần OAuth OK      │ │  ⚠️ Cần OAuth OK      │ │  ⚠️ Cần OAuth OK      │
│  ⚠️ Token còn hạn    │ │  ⚠️ Token còn hạn    │ │  ⚠️ Token còn hạn    │
└───────────────────────┘ └───────────────────────┘ └───────────────────────┘
                                    │                       │
                                    ▼                       ▼
                        ┌───────────────────────┐ ┌───────────────────────┐
                        │  GHÉP NỐI SKU         │ │  PUSH TỒN KHO        │
                        │  (SKU Mapping)        │ │  (Update Stock)       │
                        │  ⚠️ Cần OAuth OK      │ │  ⚠️ Cần OAuth OK      │
                        │  ⚠️ Cần sync products │ │  ⚠️ Cần map SKU      │
                        └───────────────────────┘ └───────────────────────┘
```

---

## 11. Acceptance Criteria

### Connection
- [x] OAuth connection qua popup window cho TikTok
- [x] Xem danh sách connected stores
- [x] Kiểm tra connection status
- [x] Refresh tokens tự động khi hết hạn
- [x] Ngắt kết nối store
- [x] Kết nối nhiều tài khoản TikTok (multi-account)

### Sync
- [x] Cấu hình sync settings
- [x] Enable/disable sync tạm thời
- [x] Xem sync statistics
- [x] Chỉ sync khi đã OAuth (kiểm tra prerequisites)

---

**Document Version:** 1.1.0
**Last Updated:** 2026-05-08
