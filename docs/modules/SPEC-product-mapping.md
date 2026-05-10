# Module: Product Platform Mapping

## 1. Overview

Module ghép nối SKU sản phẩm trên hệ thống nội bộ với SKU trên các sàn thương mại điện tử (TikTok Shop, Shopee, Lazada, Amazon, Tiki).

> **QUAN TRỌNG:** Để ghép nối SKU, người dùng phải **đã ủy quyền OAuth** với sàn trước. Sau khi ủy quyền, hệ thống sẽ sync sản phẩm từ sàn về, sau đó mới có thể ghép nối SKU.

---

## 2. Prerequisites

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    WORKFLOW SEQUENCE (PREREQUISITES)                             │
└─────────────────────────────────────────────────────────────────────────────┘

BƯỚC 1: ỦY QUYỀN OAUTH (Bắt buộc)
┌─────────────────────────────────────────────────────────────────────────────┐
│ User có tài khoản TikTok Seller                                          │
│ → Mở popup → Đăng nhập TikTok → Bấm "Cho phép"                         │
│ → Tokens được lưu vào store_connections                                    │
│ ⚠️ CHƯA ỦY QUYỀN → KHÔNG THỂ map SKU                                    │
└─────────────────────────────────────────────────────────────────────────────┘
                                   │
                                   ▼
BƯỚC 2: ĐỒNG BỘ SẢN PHẨM TỪ SÀN (Sau OAuth)
┌─────────────────────────────────────────────────────────────────────────────┐
│ Sync sản phẩm từ TikTok về hệ thống                                     │
│ → Lấy danh sách sản phẩm, SKU, biến thể từ sàn                         │
│ → Lưu platform_sku, platform_variant_id vào product_platform_mappings       │
│ ⚠️ CHƯA SYNC SẢN PHẨM → KHÔNG CÓ SKU ĐỂ MAP                            │
└─────────────────────────────────────────────────────────────────────────────┘
                                   │
                                   ▼
BƯỚC 3: GHÉP NỐI SKU (Sau OAuth + Sync Products)
┌─────────────────────────────────────────────────────────────────────────────┐
│ User ghép nối SKU sàn với SKU nội bộ                                     │
│ → Exact match: SKU trùng khớp chính xác                                  │
│ → Manual match: User tự chọn từng sản phẩm                               │
│ → Fuzzy match: Gợi ý theo tên sản phẩm                                   │
│                                                                             │
│ Kết quả: Mỗi SKU nội bộ → SKU trên sàn (product_platform_mapping)         │
└─────────────────────────────────────────────────────────────────────────────┘
                                   │
                                   ▼
BƯỚC 4: ĐỒNG BỘ TỒN KHO (Sau OAuth + Map SKU)
┌─────────────────────────────────────────────────────────────────────────────┐
│ Qua mapping → Biết SKU nội bộ nào tương ứng SKU sàn nào                  │
│ → Push tồn kho từ hệ thống lên sàn                                      │
│ → Hoặc pull tồn kho từ sàn về hệ thống                                 │
│ ⚠️ CHƯA MAP SKU → KHÔNG BIẾT CẬP NHẬT SKU NÀO                         │
└─────────────────────────────────────────────────────────────────────────────┘
```

---

## 3. Data Model

### 3.1 ProductPlatformMapping

| Field | Type | Description |
|-------|------|-------------|
| `id` | BIGINT | Primary key |
| `tenant_id` | BIGINT | Tenant reference |
| `product_variant_id` | BIGINT | Variant trên hệ thống nội bộ |
| `store_id` | BIGINT | Store (seller account) - xác định sàn và tài khoản |
| `platform` | VARCHAR(50) | Tên sàn: tiktok, shopee, lazada, amazon, tiki |
| `platform_product_id` | VARCHAR(255) | ID sản phẩm trên sàn |
| `platform_variant_id` | VARCHAR(255) | ID biến thể trên sàn (unique với platform) |
| `platform_sku` | VARCHAR(255) | SKU trên sàn |
| `platform_product_name` | VARCHAR(500) | Tên sản phẩm trên sàn |
| `platform_image_url` | VARCHAR(1000) | URL ảnh trên sàn |
| `platform_price` | DECIMAL(15,2) | Giá trên sàn |
| `platform_stock` | INT | Tồn kho trên sàn |
| `status` | ENUM | active, inactive, syncing, error |
| `error_message` | TEXT | Lỗi nếu có |
| `last_synced_at` | TIMESTAMP | Thời gian sync cuối |
| `match_type` | ENUM | exact_sku, similar_name, manual, barcode |
| `match_confidence` | DECIMAL(5,2) | Độ chính xác 0-100 |
| `platform_data` | JSONB | Dữ liệu bổ sung từ platform |
| `settings` | JSONB | Cài đặt riêng |

> **Multi-account:** Cùng một SKU nội bộ có thể map với SKU trên NHIỀU tài khoản TikTok Seller khác nhau (mỗi store_id khác nhau).

### 3.2 ProductMappingSyncLog

| Field | Type | Description |
|-------|------|-------------|
| `id` | BIGINT | Primary key |
| `tenant_id` | BIGINT | Tenant reference |
| `product_variant_id` | BIGINT | Variant reference |
| `mapping_id` | BIGINT | Mapping reference |
| `platform` | VARCHAR(50) | Platform name |
| `action` | VARCHAR(50) | create, update, delete, sync |
| `status` | ENUM | pending, success, failed |
| `request_data` | TEXT | Request payload |
| `response_data` | TEXT | Response payload |
| `error_message` | TEXT | Error if failed |
| `items_synced` | INT | Số items đã sync |

---

## 4. Match Types

### 4.1 Exact SKU Match
- So khớp chính xác SKU trên sàn với SKU nội bộ
- Độ chính xác: 100%
- Ưu tiên cao nhất
- Điều kiện: **Cần OAuth** (để lấy SKU từ sàn)

### 4.2 Manual Match
- Người dùng tự ghép nối
- Độ chính xác: 100%
- **Cần OAuth** (để hiển thị sản phẩm từ sàn để user chọn)

### 4.3 Fuzzy Match (Tên sản phẩm)
- So khớp tên sản phẩm (fuzzy match)
- Sử dụng Levenshtein distance hoặc similar_text
- Độ chính xác: 70-99%
- Cần duyệt bởi người dùng
- **Cần OAuth** (để lấy tên sản phẩm từ sàn)

### 4.4 Barcode Match
- Ghép nối qua mã vạch (EAN, UPC)
- Độ chính xác: 100%
- Không cần OAuth (barcode lưu local)

---

## 5. API Endpoints

### 5.1 CRUD Operations

| Method | Endpoint | Description | OAuth Required |
|--------|----------|-------------|----------------|
| `GET` | `/product-mappings` | List mappings (paginated) | Yes (for platform data) |
| `POST` | `/product-mappings` | Create mapping | Yes |
| `GET` | `/product-mappings/{id}` | Get mapping detail | Yes |
| `PUT` | `/product-mappings/{id}` | Update mapping | Yes |
| `DELETE` | `/product-mappings/{id}` | Delete mapping | Yes |

### 5.2 Auto Matching

| Method | Endpoint | Description | OAuth Required |
|--------|----------|-------------|----------------|
| `POST` | `/product-mappings/auto-match` | Auto match products | Yes (sync first) |
| `GET` | `/product-mappings/unmapped` | Get unmapped products | Yes (for platform) |

### 5.3 Sync Operations

| Method | Endpoint | Description | OAuth Required |
|--------|----------|-------------|----------------|
| `POST` | `/product-mappings/{id}/sync-stock` | Sync stock to platform | Yes |
| `POST` | `/product-mappings/{id}/sync-price` | Sync price to platform | Yes |
| `GET` | `/product-mappings/stats` | Get mapping statistics | No |

### 5.4 Variant Lookup

| Method | Endpoint | Description | OAuth Required |
|--------|----------|-------------|----------------|
| `GET` | `/product-mappings/variant/{variantId}` | Get mappings by variant | No |

---

## 6. Auto Matching Algorithm

### 6.1 Prerequisites Check

```
TRƯỚC KHI AUTO MATCH:
1. Store đã OAuth? (isConnected)
   → CHƯA → Return error "Cần kết nối TikTok trước"
2. Đã sync products từ sàn?
   → CHƯA → Gợi ý chạy sync products trước
```

### 6.2 By SKU (Exact Match)

```
1. Lấy danh sách SKU từ platform (cần OAuth token)
2. Với mỗi platform_sku:
   a. Tìm variant có SKU trùng khớp trong hệ thống
   b. Nếu tìm thấy → tạo mapping (match_type: exact_sku, confidence: 100)
   c. Nếu không → đánh dấu unmapped
```

### 6.3 By Name (Fuzzy Match)

```
1. Lấy danh sách sản phẩm từ platform (cần OAuth token)
2. Với mỗi platform_product:
   a. Tính độ tương đồng với tên sản phẩm nội bộ
   b. Nếu confidence >= threshold (VD: 80%) → đề xuất mapping
   c. Nếu confidence < threshold → unmapped
3. Gửi đề xuất cho user duyệt
```

### 6.4 Confidence Calculation

```php
function calculateSimilarity(string $str1, string $str2): float
{
    $str1 = trim(strtolower(remove_vietnamese_accents($str1)));
    $str2 = trim(strtolower(remove_vietnamese_accents($str2)));

    if ($str1 === $str2) return 100.0;

    similar_text($str1, $str2, $similarity);
    return round($similarity, 2);
}
```

---

## 7. Sync Workflow

### 7.1 Stock Sync Flow (Cần OAuth + Map SKU)

```
┌─────────────┐     ┌──────────────────────┐     ┌────────────────────┐
│  CHANGES    │────▶│  PRODUCT MAPPING     │────▶│  GET SKU MAPPING   │
│Thay đổi tồn │     │  SERVICE            │     │ platform_sku →      │
│kho nội bộ   │     │  (Check OAuth OK)   │     │ internal_sku       │
└─────────────┘     └──────────────────────┘     └─────────┬──────────┘
                                                           │
                                                           ▼
                                          ┌────────────────────────────┐
                                          │  API CALL TIKTOK           │
                                          │  POST /inventory/update    │
                                          │  (cần access_token)        │
                                          └────────────────────────────┘
```

### 7.2 Price Sync Flow (Cần OAuth + Map SKU)

```
┌─────────────┐     ┌──────────────────────┐     ┌────────────────────┐
│  PRICE      │────▶│  PRODUCT MAPPING     │────▶│  GET SKU MAPPING   │
│Thay đổi giá │     │  SERVICE            │     │ platform_sku →      │
│nội bộ       │     │  (Check OAuth OK)   │     │ internal_sku       │
└─────────────┘     └──────────────────────┘     └─────────┬──────────┘
                                                           │
                                                           ▼
                                          ┌────────────────────────────┐
                                          │  API CALL TIKTOK           │
                                          │  POST /product/update      │
                                          │  (cần access_token)        │
                                          └────────────────────────────┘
```

---

## 8. Platform-Specific Notes

### 8.1 TikTok Shop

- **Cần OAuth2 authentication** (mở popup → authorize)
- Rate limit: 500 requests/minute
- Sync inventory qua API riêng
- Mỗi TikTok seller account có SKU riêng → map riêng
- Token hết hạn sau 2 giờ → refresh tự động

### 8.2 Shopee (Future)

- OAuth2 với partner ID
- Rate limit: 1000 requests/minute
- Cần chuyển đổi định dạng SKU
- Multi-account: Mỗi shop có token riêng

### 8.3 Lazada (Future)

- OAuth2 với app key/secret
- Rate limit: 100 requests/minute
- API base: https://api.lazada.com/rest

### 8.4 Amazon (Future)

- MWS API hoặc SP-API
- Rate limit theo endpoint
- Yêu cầu SKU format riêng

### 8.5 Tiki (Future)

- OAuth2
- Rate limit: 100 requests/minute
- API base: https://api.tiki.vn

---

## 9. Frontend Components

### 9.1 Prerequisite Check Component

```tsx
// Kiểm tra OAuth trước khi cho phép mapping
const ProductMappingPage = () => {
  const { data: syncStatus } = useTikTokSyncStatus(storeId);

  if (!syncStatus?.connected) {
    return (
      <div>
        <Warning> Cần kết nối TikTok trước khi ghép nối SKU </Warning>
        <Button onClick={openOAuthPopup}>Kết nối TikTok</Button>
      </div>
    );
  }

  return <MappingList />;
};
```

### 9.2 MappingListPage

- Filter theo platform, status, store (account)
- Search theo SKU, tên
- Bulk actions
- Hiển thị account (store) đã kết nối

### 9.3 MappingDetailModal

- Hiển thị chi tiết mapping
- Edit mapping
- Xem lịch sử sync
- **Show OAuth status**

### 9.4 AutoMatchWizard

- **Step 0: Kiểm tra OAuth** (bắt buộc)
  - Nếu chưa kết nối → Hướng dẫn kết nối trước
  - Nếu đã kết nối → Tiếp tục
- Step 1: Sync sản phẩm từ platform (gọi API sync)
- Step 2: Review và duyệt matches (exact + fuzzy)
- Step 3: Confirm

### 9.5 UnmappedProductsList

- Danh sách sản phẩm chưa map
- Actions: Map manually, Ignore
- **Yêu cầu đã OAuth**

---

## 10. Acceptance Criteria

### Prerequisites
- [x] OAuth connection (popup) trước khi mapping
- [x] Kiểm tra đã OAuth trước khi gọi sync/mapping APIs

### Mapping Features
- [x] Tạo mapping thủ công
- [x] Ghép nối tự động theo SKU (cần OAuth)
- [x] Ghép nối tự động theo tên (fuzzy) (cần OAuth)
- [x] Bulk matching
- [x] Xem thống kê mapping

### Sync Features
- [x] Đồng bộ stock lên platform (cần OAuth + map)
- [x] Đồng bộ giá lên platform (cần OAuth + map)
- [x] Ghi log đồng bộ

---

## 11. Future Enhancements

- [ ] Auto-sync theo schedule
- [ ] Conflict resolution khi có SKU trùng
- [ ] Bulk sync với queue
- [ ] Retry mechanism cho failed syncs
- [ ] Webhook notifications từ platforms

---

**Document Version:** 1.1.0
**Last Updated:** 2026-05-08
