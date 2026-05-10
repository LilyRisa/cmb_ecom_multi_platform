# Module: Order Management - Chi Tiết Workflow

## 1. Overview

Module quản lý đơn hàng với luồng xử lý chi tiết từ lúc đơn được tạo trên sàn đến khi giao hàng thành công. Hỗ trợ đa sàn: TikTok Shop, Shopee, Lazada và đơn hàng thủ công.

> **QUAN TRỌNG - OAuth Prerequisites:** Đơn hàng từ các sàn (TikTok, Shopee) chỉ được sync vào hệ thống khi người dùng đã hoàn tất **OAuth authorization** với sàn đó trước.

---

## 2. Order Workflow Chi Tiết

### 2.1 Sơ đồ luồng xử lý đơn hàng

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                        LUỒNG XỬ LÝ ĐƠN HÀNG                                │
└─────────────────────────────────────────────────────────────────────────────┘

┌─────────────┐     ┌─────────────┐     ┌─────────────┐     ┌─────────────┐
│   PENDING   │────▶│  CONFIRMED  │────▶│ PROCESSING  │────▶│AWAITING_    │
│  Chờ xử lý │     │Đã xác nhận │     │Chuẩn bị hàng│     │   PRINT     │
└─────────────┘     └─────────────┘     └─────────────┘     │  Chờ in     │
                                                            └──────┬──────┘
                                                                   │
         ┌────────────────────────────────────────────────────────┘
         │
         ▼
┌─────────────────┐     ┌─────────────┐     ┌─────────────┐     ┌─────────────┐
│  READY_TO_SHIP  │────▶│ PICKING_UP  │────▶│   SHIPPED   │────▶│ IN_TRANSIT  │
│ Sẵn sàng giao  │     │Chờ lấy hàng│     │Đã giao ĐVVC │     │Đang vận chuyển│
└─────────────────┘     └─────────────┘     └─────────────┘     └──────┬──────┘
                                                                           │
         ┌────────────────────────────────────────────────────────────────┘
         │
         ▼
┌─────────────────┐     ┌─────────────┐
│    DELIVERED    │     │   FAILED_   │
│  Đã giao hàng   │     │   DELIVERY  │
└─────────────────┘     │ Giao thất bại│
                        └─────────────┘

┌─────────────┐
│  CANCELLED  │◀──────── Mọi trạng thái có thể hủy
│   Đã hủy   │
└─────────────┘
```

### 2.2 Chi tiết từng bước workflow

#### Bước 0: PENDING - Chờ xử lý
- **Mô tả:** Đơn hàng mới được tạo hoặc sync từ sàn
- **Nguồn:** TikTok Shop webhook, Shopee webhook, tạo thủ công
- **Thao tác cho phép:**
  - Xác nhận đơn hàng (confirm)
  - Hủy đơn hàng (cancel)

#### Bước 1: CONFIRMED - Đã xác nhận
- **Mô tả:** Đơn hàng đã được xác nhận, sẵn sàng chuẩn bị
- **Thao tác cho phép:**
  - Bắt đầu chuẩn bị hàng (startPreparing)
  - Đánh dấu sẵn sàng in (markAsReadyToPrint)
  - Hủy đơn hàng (cancel)
- **Tự động:** Kiểm tra tồn kho

#### Bước 2: PROCESSING - Đang chuẩn bị
- **Mô tả:** Nhân viên đang chuẩn bị hàng trong kho
- **Thao tác cho phép:**
  - Đánh dấu sẵn sàng in (markAsReadyToPrint)
  - Hủy đơn hàng (cancel)
- **Tự động:** Reserve stock từ inventory

#### Bước 3: AWAITING_PRINT - Chờ in
- **Mô tả:** Đơn hàng đã được chuẩn bị xong, chờ in vận đơn
- **Thao tác cho phép:**
  - In đơn hàng (print)
  - Hủy đơn hàng (cancel)
- **Tích hợp:** Gửi thông tin lên TikTok Shop khi bấm nút này

#### Bước 4: READY_TO_SHIP - Sẵn sàng giao
- **Mô tả:** Đơn đã in xong, sẵn sàng giao cho ĐVVC
- **Thao tác cho phép:**
  - Giao hàng cho ĐVVC (handOver) - quét đơn
  - In lại (reprint)
  - Hủy đơn hàng (cancel)

#### Bước 5: PICKING_UP - Chờ lấy hàng
- **Mô tả:** Đơn đã bàn giao cho ĐVVC, đang chờ ĐVVC xác nhận
- **Thao tác cho phép:**
  - Xác nhận ĐVVC đã lấy hàng (confirmPickup)
  - Hủy đơn hàng (cancel) - cần hoàn hàng

#### Bước 6: SHIPPED - Đã giao cho ĐVVC
- **Mô tả:** ĐVVC đã xác nhận lấy hàng thành công
- **Thao tác cho phép:**
  - Cập nhật đang vận chuyển (markAsInTransit)
  - Đánh dấu giao thất bại nếu ĐVVC không lấy được

#### Bước 7: IN_TRANSIT - Đang vận chuyển
- **Mô tả:** Đơn hàng đang được vận chuyển
- **Nguồn cập nhật:** Webhook từ ĐVVC, quét mã vạch
- **Thao tác cho phép:**
  - Xác nhận đã giao hàng (markAsDelivered)
  - Đánh dấu giao thất bại (markDeliveryFailed)

#### Bước 8: DELIVERED - Đã giao hàng
- **Mô tả:** Đơn hàng giao thành công
- **Tự động:** Cập nhật inventory (giảm tồn kho)

#### Bước 9: FAILED_DELIVERY - Giao thất bại
- **Mô tả:** Đơn vị vận chuyển không giao được
- **Thao tác cho phép:**
  - Giao lại (chuyển về IN_TRANSIT)
  - Hủy đơn và hoàn hàng

---

## 3. Thao tác Quét Đơn (Tương lai)

### 3.1 Mục đích
Thao tác quét đơn bằng điện thoại để xác nhận:
- Đơn hàng đã được đóng gói đầy đủ
- Không thiếu hàng
- Thông tin khớp với đơn

### 3.2 Luồng quét
```
1. Nhân viên mở app quét trên điện thoại
2. Quét mã vận đơn trên kiện hàng
3. Hệ thống hiển thị thông tin đơn hàng
4. Nhân viên xác nhận:
   - Đủ hàng → Bấm "Xác nhận đóng gói"
   - Thiếu hàng → Bấm "Báo thiếu hàng"
5. Hệ thống cập nhật trạng thái
6. Gửi thông tin lên sàn (nếu cần)
```

### 3.3 API cho quét
```
POST /api/v1/orders/{id}/workflow/handover
{
  "tracking_number": "VC123456789",
  "carrier": "GHTK",
  "notes": "Đã kiểm tra đầy đủ"
}
```

---

## 4. Ghép nối SKU Sản phẩm (Product Platform Mapping)

### 4.1 Prerequisites (Bắt buộc)

> **Cảnh báo:** Người dùng phải hoàn tất **OAuth authorization** với sàn trước khi ghép nối SKU. Thứ tự bắt buộc:

```
1. KẾT NỐI OAUTH ← BẮT BUỘC TRƯỚC TIÊN
   └── User mở popup → đăng nhập TikTok → bấm "Cho phép"
   └── Tokens được lưu

2. ĐỒNG BỘ SẢN PHẨM (Sau OAuth)
   └── Lấy danh sách sản phẩm từ sàn
   └── Có SKU để map

3. GHÉP NỐI SKU (Sau OAuth + Sync Products)
   └── Map SKU nội bộ với SKU trên sàn
```

### 4.2 Mục đích
Ghép nối SKU sản phẩm trên hệ thống nội bộ với SKU trên các sàn thương mại:
- TikTok Shop
- Shopee
- Lazada
- Amazon
- Tiki

### 4.2 Các loại ghép nối

| Loại | Mô tả | Độ chính xác |
|------|--------|---------------|
| `exact_sku` | SKU trùng khớp chính xác | 100% |
| `similar_name` | Tên sản phẩm tương tự (fuzzy match) | 70-99% |
| `manual` | Ghép nối thủ công bởi người dùng | 100% |
| `barcode` | Ghép nối qua mã vạch | 100% |

### 4.3 Cấu trúc Mapping

```typescript
interface ProductPlatformMapping {
  id: number;
  tenant_id: number;
  product_variant_id: number;  // Biến thể trên hệ thống
  platform: 'tiktok' | 'shopee' | 'lazada' | 'amazon' | 'tiki';
  platform_product_id: string;  // ID sản phẩm trên sàn
  platform_variant_id: string;  // ID biến thể trên sàn
  platform_sku: string;         // SKU trên sàn
  platform_product_name: string;
  platform_price: number;
  platform_stock: number;
  status: 'active' | 'inactive' | 'syncing' | 'error';
  match_type: 'exact_sku' | 'similar_name' | 'manual' | 'barcode';
  match_confidence: number;     // 0-100
  last_synced_at: datetime;
}
```

### 4.4 Workflow ghép nối

```
┌─────────────┐     ┌─────────────┐     ┌─────────────┐
│   SYNC      │────▶│   MATCH    │────▶│   REVIEW    │
│Đồng bộ sản  │     │Ghép nối tự │     │Duyệt ghép   │
│phẩm từ sàn  │     │động        │     │nối          │
└─────────────┘     └─────────────┘     └──────┬──────┘
                           │                    │
                           ▼                    ▼
                    ┌─────────────┐     ┌─────────────┐
                    │  MATCHED    │     │UNMATCHED    │
                    │Đã ghép nối  │     │Chưa ghép nối│
                    └─────────────┘     └─────────────┘
```

### 4.5 Đồng bộ Inventory

```
┌─────────────┐     ┌─────────────┐     ┌─────────────┐
│  INVENTORY  │────▶│  PLATFORM   │────▶│   CONFIRM   │
│Cập nhật tồn │     │MAPPING      │     │Xác nhận đồng│
│kho nội bộ   │     │Service      │     │bộ           │
└─────────────┘     └─────────────┘     └─────────────┘
                           │
                           ▼
                    ┌─────────────┐
                    │  API CALL   │
                    │Gọi API sàn  │
                    │cập nhật tồn │
                    └─────────────┘
```

---

## 5. API Endpoints

### 5.1 Order Workflow APIs

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/orders/{id}/workflow` | Lấy chi tiết workflow |
| POST | `/orders/{id}/workflow/confirm` | Xác nhận đơn hàng |
| POST | `/orders/{id}/workflow/prepare` | Bắt đầu chuẩn bị |
| POST | `/orders/{id}/workflow/ready-to-print` | Đánh dấu sẵn sàng in |
| POST | `/orders/{id}/workflow/print` | In đơn hàng |
| POST | `/orders/{id}/workflow/handover` | Giao hàng cho ĐVVC |
| POST | `/orders/{id}/workflow/confirm-pickup` | Xác nhận ĐVVC lấy hàng |
| POST | `/orders/{id}/workflow/in-transit` | Đang vận chuyển |
| POST | `/orders/{id}/workflow/delivered` | Đã giao hàng |
| POST | `/orders/{id}/workflow/delivery-failed` | Giao thất bại |
| POST | `/orders/{id}/workflow/carrier-event` | Event từ ĐVVC |

### 5.2 Bulk Workflow APIs

| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | `/orders/workflow/bulk-ready-to-print` | Bulk đánh dấu sẵn sàng in |
| POST | `/orders/workflow/bulk-print` | Bulk in đơn |

### 5.3 Product Mapping APIs

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/product-mappings` | Danh sách mappings |
| POST | `/product-mappings` | Tạo mapping mới |
| GET | `/product-mappings/{id}` | Chi tiết mapping |
| PUT | `/product-mappings/{id}` | Cập nhật mapping |
| DELETE | `/product-mappings/{id}` | Xóa mapping |
| POST | `/product-mappings/auto-match` | Ghép nối tự động |
| GET | `/product-mappings/unmapped` | Sản phẩm chưa map |
| GET | `/product-mappings/stats` | Thống kê |
| POST | `/product-mappings/{id}/sync-stock` | Đồng bộ stock |
| POST | `/product-mappings/{id}/sync-price` | Đồng bộ giá |
| GET | `/product-mappings/variant/{variantId}` | Mappings theo variant |

---

## 6. Database Schema

### 6.1 Bảng orders (mở rộng)

```sql
-- Thêm các cột workflow
ALTER TABLE orders ADD COLUMN workflow_status VARCHAR(50);
ALTER TABLE orders ADD COLUMN print_status ENUM('pending','printed','failed') DEFAULT 'pending';
ALTER TABLE orders ADD COLUMN printed_at TIMESTAMP;
ALTER TABLE orders ADD COLUMN printed_by BIGINT;
ALTER TABLE orders ADD COLUMN handed_over_at TIMESTAMP;
ALTER TABLE orders ADD COLUMN handed_over_by BIGINT;
ALTER TABLE orders ADD COLUMN carrier_confirmed_at TIMESTAMP;
ALTER TABLE orders ADD COLUMN delivery_attempts INT DEFAULT 0;
ALTER TABLE orders ADD COLUMN estimated_delivery DATE;

-- Bảng log in đơn
CREATE TABLE order_print_logs (
    id BIGSERIAL PRIMARY KEY,
    order_id BIGINT REFERENCES orders(id),
    print_type VARCHAR(50),
    status ENUM('pending','success','failed'),
    error_message TEXT,
    printer_name VARCHAR(100),
    metadata JSONB,
    printed_by BIGINT REFERENCES users(id),
    created_at TIMESTAMP,
    updated_at TIMESTAMP
);

-- Bảng log giao hàng
CREATE TABLE order_delivery_logs (
    id BIGSERIAL PRIMARY KEY,
    order_id BIGINT REFERENCES orders(id),
    event_type VARCHAR(50),
    event_description TEXT,
    location VARCHAR(255),
    event_time TIMESTAMP,
    event_data JSONB,
    source VARCHAR(50) DEFAULT 'internal',
    created_by BIGINT REFERENCES users(id),
    created_at TIMESTAMP,
    updated_at TIMESTAMP
);
```

### 6.2 Bảng product_platform_mappings

```sql
CREATE TABLE product_platform_mappings (
    id BIGSERIAL PRIMARY KEY,
    tenant_id BIGINT REFERENCES tenants(id),
    product_variant_id BIGINT REFERENCES product_variants(id),

    -- Platform info
    platform VARCHAR(50),
    platform_product_id VARCHAR(255),
    platform_variant_id VARCHAR(255),
    platform_sku VARCHAR(255),
    platform_product_name VARCHAR(500),
    platform_image_url VARCHAR(1000),
    platform_price DECIMAL(15,2),
    platform_stock INT,

    -- Status
    status ENUM('active','inactive','syncing','error'),
    error_message TEXT,
    last_synced_at TIMESTAMP,

    -- Match info
    match_type ENUM('exact_sku','similar_name','manual','barcode'),
    match_confidence DECIMAL(5,2),

    -- Extra
    platform_data JSONB,
    settings JSONB,
    created_at TIMESTAMP,
    updated_at TIMESTAMP,
    deleted_at TIMESTAMP,

    UNIQUE(tenant_id, platform, platform_variant_id)
);
```

---

## 7. Frontend Components

### 7.1 Order Workflow Actions

```tsx
// Component thao tác workflow trên OrderDetailDrawer
interface WorkflowActionsProps {
  order: Order;
  onAction: (action: string) => void;
}

// Các nút thao tác theo trạng thái
const getWorkflowActions = (status: OrderStatus) => {
  switch (status) {
    case 'pending':
      return ['Xác nhận', 'Hủy'];
    case 'confirmed':
      return ['Bắt đầu chuẩn bị', 'Sẵn sàng in', 'Hủy'];
    case 'processing':
      return ['Sẵn sàng in', 'Hủy'];
    case 'awaiting_print':
      return ['In đơn', 'Hủy'];
    case 'ready_to_ship':
      return ['Quét giao hàng', 'In lại'];
    case 'picking_up':
      return ['Xác nhận ĐVVC lấy'];
    case 'shipped':
      return ['Cập nhật vận chuyển'];
    case 'in_transit':
      return ['Đã giao', 'Giao thất bại'];
    default:
      return [];
  }
};
```

### 7.2 Product Mapping UI

```tsx
// Component quản lý SKU Mapping
interface MappingListProps {
  platform: Platform;
  onMatch: (variantId: number) => void;
}

// Workflow mapping
1. Chọn platform (TikTok/Shopee/Lazada)
2. Sync sản phẩm từ platform
3. Xem danh sách ghép nối tự động
4. Duyệt/ghợp những sản phẩm chưa map
5. Map thủ công nếu cần
```

---

## 8. Acceptance Criteria

### Order Workflow
- [x] Đơn hàng mới sync về ở trạng thái PENDING
- [x] Có thể xác nhận, chuẩn bị, in đơn theo luồng
- [x] Giao hàng cho ĐVVC qua quét (tương lai)
- [x] Cập nhật trạng thái từ webhook ĐVVC
- [x] Giao hàng thành công/thất bại được xử lý
- [x] Bulk actions cho workflow (in hàng loạt)

### Product Platform Mapping
- [x] Tạo mapping thủ công
- [x] Ghép nối tự động theo SKU
- [x] Ghép nối tự động theo tên sản phẩm
- [x] Thống kê mapping
- [x] Đồng bộ stock từ hệ thống lên sàn
- [x] Đồng bộ giá từ hệ thống lên sàn

---

## 9. Tương lai (Future)

### 9.1 Quét đơn bằng điện thoại
- App mobile để quét mã vạch
- Xác nhận đóng gói
- Báo thiếu hàng

### 9.2 Tích hợp Shopee
- OAuth connection
- Sync orders từ Shopee
- Sync products
- Sync inventory

### 9.3 Giao hàng nhanh
- Tích hợp GHN, GHTK, J&T
- Tạo vận đơn tự động
- Track shipment real-time

---

**Document Version:** 1.2.0
**Last Updated:** 2026-05-07
