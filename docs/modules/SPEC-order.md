# Module: Order Management

## 1. Overview

This module handles order creation, processing, status management, and fulfillment tracking. Supports multi-platform orders from TikTok Shop, Shopee, Lazada, and manual orders.

---

## 2. Order Types

| Type | Source | Description |
|------|--------|-------------|
| Manual | Platform | Orders created in the platform |
| TikTok | TikTok Shop | Orders synced from TikTok |
| Shopee | Shopee | Orders synced from Shopee (future) |
| Lazada | Lazada | Orders synced from Lazada (future) |

---

## 3. Order Status Flow

```
                    ┌─────────────┐
                    │   Pending   │
                    └──────┬──────┘
                           │
              ┌────────────┼────────────┐
              │            │            │
              ▼            ▼            ▼
        ┌──────────┐ ┌──────────┐ ┌──────────┐
        │Cancelled │ │ Confirmed│ │ Cancelled│
        └──────────┘ └────┬─────┘ └──────────┘
                          │
                          ▼
                   ┌────────────┐
                   │ Processing │
                   └──────┬─────┘
                          │
              ┌───────────┴───────────┐
              │                       │
              ▼                       ▼
        ┌──────────┐          ┌──────────┐
        │ Shipped  │          │ Cancelled│
        └────┬─────┘          └──────────┘
              │
              ▼
        ┌──────────┐
        │ Delivered│
        └──────────┘
```

### Extended Statuses (TikTok)
- `on_hold`: Order is on hold (TikTok ON_HOLD)
- `partially_shipped`: Some items shipped (TikTok PARTIALLY_SHIPPING)

---

## 4. Features

### 4.1 Manual Order Creation

| Feature | Description |
|---------|-------------|
| Create Order | Add customer, items, shipping |
| Apply Discount | Percentage or fixed amount |
| Calculate Shipping | Based on weight/location |
| Add Notes | Customer/internal notes |

### 4.2 Order Processing

| Feature | Description |
|---------|-------------|
| Validate Order | Check stock availability |
| Allocate Stock | Reserve inventory |
| Generate Order # | Unique order number |
| Send Notifications | Email/SMS confirmation |

### 4.3 Fulfillment

| Feature | Description |
|---------|-------------|
| Add Tracking | Enter tracking number |
| Update Status | Shipped, Delivered |
| Print Label | Generate shipping label |
| Send Tracking | Notify customer |

### 4.4 Bulk Actions

| Feature | Description |
|---------|-------------|
| Bulk Status Update | Update multiple orders at once |
| Bulk Print Waybill | Print shipping labels for multiple orders |
| Split Order | Split order items into new order |

### 4.5 TikTok Integration

| Feature | Description |
|---------|-------------|
| OAuth Authorization | Yêu cầu user ủy quyền TikTok trước khi sync (popup window) |
| Multi-Account Support | Sync đơn từ nhiều tài khoản TikTok Seller |
| Auto Sync | Sync đơn từ TikTok Shop (yêu cầu đã OAuth) |
| Status Mapping | Map TikTok statuses sang trạng thái nội bộ |
| Buyer Info | Capture buyer nickname, avatar |
| Shipping Info | Capture delivery options, providers |
| Package Info | Track multiple packages per order |

> **Prerequisite:** Người dùng phải hoàn tất OAuth authorization với TikTok (mở popup, đăng nhập, bấm "Cho phép") trước khi đơn hàng TikTok được đồng bộ vào hệ thống.

---

## 5. Order Service

### 5.1 Core Methods

```php
class OrderService
{
    // List orders with filters
    public function list(Tenant $tenant, array $filters, int $perPage, int $page): LengthAwarePaginator;

    // Create manual order
    public function create(Tenant $tenant, array $data): Order;

    // Update order
    public function update(Order $order, array $data): Order;

    // Calculate order totals
    public function calculateTotals(Order $order, array $data): Order;

    // Process order (validate, allocate, etc)
    public function processOrder(Order $order, int $userId): Order;

    // Update order status
    public function updateStatus(Order $order, string $newStatus, ?string $notes, ?int $userId): Order;

    // Cancel order
    public function cancel(Order $order, string $reason, ?int $userId): Order;

    // Add fulfillment
    public function addFulfillment(Order $order, array $data): Fulfillment;

    // Get order stats
    public function getStats(Tenant $tenant, ?string $startDate, ?string $endDate): array;
}
```

### 5.2 Order Processing Flow

```mermaid
flowchart TD
    A[Create Order] --> B[Validate Items]
    B --> C{Valid?}
    C -->|No| D[Return Error]
    C -->|Yes| E[Check Inventory]
    E --> F{Has Stock?}
    F -->|No| G[Mark as Backorder]
    F -->|Yes| H[Reserve Stock]
    H --> I[Calculate Totals]
    G --> I
    I --> J[Apply Discounts]
    J --> K[Calculate Shipping]
    K --> L[Generate Order Number]
    L --> M[Save Order]
    M --> N[Dispatch Events]
    N --> O[Send Notifications]
```

---

## 6. API Endpoints

### Orders

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/orders` | List orders (paginated, filterable) |
| POST | `/orders` | Create manual order |
| GET | `/orders/{id}` | Get order detail |
| PUT | `/orders/{id}` | Update order |
| DELETE | `/orders/{id}` | Cancel order |
| POST | `/orders/{order}/process` | Process order |
| POST | `/orders/{order}/status` | Update status |
| POST | `/orders/{order}/cancel` | Cancel order with reason |
| GET | `/orders/{order}/timeline` | Get status history |
| POST | `/orders/{order}/fulfillment` | Add tracking |
| GET | `/orders/{order}/tracking` | Get tracking info |
| GET | `/orders/stats` | Get order statistics |
| GET | `/orders/export` | Export orders to CSV |

### Bulk Actions

| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | `/orders/bulk/status` | Bulk update status |
| POST | `/orders/bulk/print-waybill` | Bulk print waybills |
| POST | `/orders/{order}/split` | Split order |

---

## 7. Data Models

### 7.1 Order Model

```php
class Order extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'store_id',
        'order_number',
        'store_order_id',
        'external_order_id',
        'external_platform',
        'status',
        'source',
        'subtotal',
        'discount_amount',
        'shipping_amount',
        'tax_amount',
        'total_amount',
        'currency',
        'customer_name',
        'customer_email',
        'customer_phone',
        'shipping_address',
        'billing_address',
        'customer_notes',
        'seller_note',
        'internal_notes',
        'order_date',
        'paid_at',
        'shipped_at',
        'delivered_at',
        'tiktok_data',
    ];

    protected $casts = [
        'shipping_address' => 'array',
        'billing_address' => 'array',
        'tiktok_data' => 'array',
        'subtotal' => 'decimal:2',
        'total_amount' => 'decimal:2',
    ];

    public const STATUS_PENDING = 'pending';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_SHIPPED = 'shipped';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_ON_HOLD = 'on_hold';
    public const STATUS_PARTIALLY_SHIPPED = 'partially_shipped';

    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'Chờ xử lý',
        self::STATUS_CONFIRMED => 'Đã xác nhận',
        self::STATUS_PROCESSING => 'Đang xử lý',
        self::STATUS_SHIPPED => 'Đã giao cho ĐVVC',
        self::STATUS_DELIVERED => 'Đã giao hàng',
        self::STATUS_CANCELLED => 'Đã hủy',
        self::STATUS_ON_HOLD => 'Tạm giữ',
        self::STATUS_PARTIALLY_SHIPPED => 'Giao một phần',
    ];

    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_TIKTOK = 'tiktok';
    public const SOURCE_SHOPEE = 'shopee';
    public const SOURCE_LAZADA = 'lazada';
}
```

### 7.2 OrderItem Model

```php
class OrderItem extends Model
{
    protected $fillable = [
        'order_id',
        'variant_id',
        'external_item_id',
        'product_name',
        'variant_name',
        'sku',
        'quantity',
        'unit_price',
        'discount_amount',
        'total_amount',
        'image_url',
        'tiktok_sku_info',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'quantity' => 'integer',
        'tiktok_sku_info' => 'array',
    ];
}
```

### 7.3 Fulfillment Model

```php
class Fulfillment extends Model
{
    protected $fillable = [
        'order_id',
        'tracking_number',
        'carrier',
        'carrier_id',
        'status',
        'shipping_method',
        'label_url',
        'tracking_url',
        'shipped_at',
        'delivered_at',
        'tiktok_package_data',
    ];

    protected $casts = [
        'shipped_at' => 'datetime',
        'delivered_at' => 'datetime',
        'tiktok_package_data' => 'array',
    ];
}
```

---

## 8. TikTok Data Structure

### 8.1 tiktok_data Field

```php
[
    'user_id' => string,              // TikTok user ID
    'buyer_nickname' => string,       // Buyer's nickname
    'buyer_avatar' => string,        // Buyer's avatar URL
    'is_cod' => bool,                 // Cash on delivery
    'is_exchange_order' => bool,      // Exchange order
    'is_replacement_order' => bool,   // Replacement order
    'is_subscription_order' => bool,   // Subscription order
    'is_sample_order' => bool,        // Sample order
    'is_buyer_request_cancel' => bool, // Buyer requested cancellation
    'fulfillment_type' => string,     // FULFILLMENT_BY_SELLER, FULFILLMENT_BY_TIKTOK
    'shipping_type' => string,        // TIKTOK, SELLER, TIKTOK_DIGITAL
    'shipping_provider' => string,     // Shipping provider name
    'tracking_number' => string,       // Tracking number
    'delivery_option_id' => string,    // Delivery option ID
    'delivery_option_name' => string,  // Delivery option name
    'order_type' => string,            // NORMAL, PRE_ORDER, etc.
    'cancel_reason' => string,          // Cancellation reason
    'cancellation_initiator' => string, // SELLER, BUYER, SYSTEM
    'cancel_time' => int,              // Unix timestamp
    'pickup_id' => string,             // Pickup ID
    'awb_number' => string,            // AWB number
    'split_or_combine_tag' => string,  // SPLIT, COMBINED
    'auto_combine_group_id' => string, // Auto combine group ID
    'has_updated_recipient_address' => bool, // Address was updated
    'platform_order_id' => string,     // Platform's order ID
]
```

### 8.2 Status Mapping

| TikTok Status | Internal Status | Label |
|---------------|-----------------|-------|
| UNPAID | pending | Chưa thanh toán |
| ON_HOLD | on_hold | Đang chờ xử lý |
| AWAITING_SHIPMENT | confirmed | Chờ giao hàng |
| PARTIALLY_SHIPPING | partially_shipped | Giao một phần |
| AWAITING_COLLECTION | shipped | Chờ lấy hàng |
| IN_TRANSIT | shipped | Đang vận chuyển |
| DELIVERED | delivered | Đã giao hàng |
| COMPLETED | delivered | Hoàn thành |
| CANCELLED | cancelled | Đã hủy |

---

## 9. Order Number Generation

```php
// Format: YY + 6-digit sequence
// Example: 2600001 (Year 2026, sequence 000001)

function generateOrderNumber(Tenant $tenant): string
{
    $year = date('y');

    $lastOrder = Order::where('tenant_id', $tenant->id)
        ->whereYear('created_at', now()->year)
        ->orderBy('order_number', 'desc')
        ->first();

    $sequence = 1;
    if ($lastOrder) {
        $sequence = (int) substr($lastOrder->order_number, 2) + 1;
    }

    return $year . str_pad($sequence, 6, '0', STR_PAD_LEFT);
}
```

---

## 10. Events

| Event | Trigger | Actions |
|-------|---------|---------|
| `OrderCreated` | New order | Send notification, allocate stock |
| `OrderConfirmed` | Status change | Update inventory |
| `OrderShipped` | Add tracking | Send tracking to customer |
| `OrderDelivered` | Status change | Send confirmation |
| `OrderCancelled` | Cancel | Restore inventory |

---

## 11. Frontend Components

### 11.1 OrderList Page

- Status tabs (All, Pending, Confirmed, Processing, Shipped, Delivered, Cancelled)
- Search by order number, customer name, phone
- Advanced filters (date range, amount range, source, COD)
- Bulk selection and actions
- Pagination

### 11.2 OrderDetailDrawer

- Tabbed interface (Info, Items, History)
- Customer information
- Shipping address
- Payment summary
- Order timeline
- Status update
- Cancel order

### 11.3 Modals

- `OrderFiltersModal`: Advanced filtering
- `OrderStatusModal`: Update order status
- `OrderCancelModal`: Cancel with reason

---

## 12. Acceptance Criteria

- [x] Create manual order with items
- [x] Apply discounts to order
- [x] Calculate shipping fees
- [x] View order list with filters
- [x] View order detail
- [x] Update order status
- [x] Cancel order (restore inventory)
- [x] Add tracking number
- [x] View order timeline
- [x] Export orders
- [x] Bulk update status
- [x] Bulk print waybill
- [x] Split order
- [x] Sync orders from TikTok
- [x] Map TikTok statuses

---

**Document Version:** 1.1.0
**Last Updated:** 2026-05-07
