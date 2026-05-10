# API Documentation

## 1. API Overview

**Base URL:** `https://api.cmb-ecom.com/v1`

**Authentication:** Bearer Token (JWT)

**Content-Type:** `application/json`

---

## 2. Authentication

### 2.1 Login

```
POST /auth/login
```

**Request:**
```json
{
    "email": "user@example.com",
    "password": "password123"
}
```

**Response (200):**
```json
{
    "success": true,
    "data": {
        "user": {
            "id": "uuid",
            "email": "user@example.com",
            "name": "John Doe",
            "role": "admin",
            "tenant": {
                "id": "uuid",
                "name": "My Store",
                "slug": "my-store"
            }
        },
        "token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...",
        "refresh_token": "refresh_token_here",
        "expires_in": 3600
    }
}
```

### 2.2 OAuth Login

```
GET /auth/oauth/{provider}
```
Providers: `google`, `github`

**Response (302):** Redirect to OAuth provider

### 2.3 OAuth Callback

```
GET /auth/oauth/{provider}/callback
```

**Query Parameters:**
- `code` - OAuth authorization code
- `state` - CSRF state token

**Response (200):**
```json
{
    "success": true,
    "data": {
        "user": { ... },
        "token": "...",
        "is_new_user": true
    }
}
```

### 2.4 Refresh Token

```
POST /auth/refresh
```

**Request:**
```json
{
    "refresh_token": "refresh_token_here"
}
```

### 2.5 Logout

```
POST /auth/logout
```

**Headers:** `Authorization: Bearer {token}`

---

## 3. Dashboard

### 3.1 Get Dashboard Stats

```
GET /dashboard
```

**Response (200):**
```json
{
    "success": true,
    "data": {
        "overview": {
            "total_revenue": 125000000,
            "revenue_change": 12.5,
            "total_orders": 156,
            "orders_change": 8.2,
            "total_products": 342,
            "low_stock_count": 15
        },
        "revenue_by_day": [
            { "date": "2026-05-01", "amount": 4500000 },
            { "date": "2026-05-02", "amount": 5200000 }
        ],
        "orders_by_channel": [
            { "channel": "tiktok", "count": 89, "amount": 45000000 },
            { "channel": "manual", "count": 67, "amount": 80000000 }
        ],
        "recent_orders": [
            {
                "id": "uuid",
                "order_number": "260001",
                "customer_name": "Nguyen Van A",
                "total_amount": 350000,
                "status": "pending",
                "created_at": "2026-05-07T10:30:00Z"
            }
        ],
        "low_stock_products": [
            {
                "id": "uuid",
                "name": "Product Name",
                "sku": "SKU001",
                "total_stock": 3
            }
        ]
    }
}
```

---

## 4. Products

### 4.1 List Products

```
GET /products
```

**Query Parameters:**
| Param | Type | Description |
|-------|------|-------------|
| page | int | Page number (default: 1) |
| per_page | int | Items per page (default: 20, max: 100) |
| search | string | Search by name or SKU |
| status | string | Filter by status: draft, active, archived |
| category | string | Filter by category |
| store_id | uuid | Filter by assigned store |
| sort | string | Sort field |
| order | string | Sort order: asc, desc |

**Response (200):**
```json
{
    "success": true,
    "data": [
        {
            "id": "uuid",
            "name": "Product Name",
            "sku": "SKU001",
            "status": "active",
            "cost_price": 50000,
            "selling_price": 89000,
            "total_stock": 150,
            "variants_count": 3,
            "images": [
                { "url": "https://...", "is_primary": true }
            ],
            "created_at": "2026-05-01T10:00:00Z"
        }
    ],
    "meta": {
        "current_page": 1,
        "per_page": 20,
        "total": 342,
        "last_page": 18
    }
}
```

### 4.2 Create Product

```
POST /products
```

**Request:**
```json
{
    "name": "T-Shirt",
    "sku": "TSHIRT001",
    "description": "Cotton t-shirt",
    "cost_price": 50000,
    "selling_price": 89000,
    "category": "Clothing",
    "weight": 0.2,
    "attributes": {
        "material": "cotton",
        "origin": "Vietnam"
    },
    "images": [
        { "url": "https://storage.example.com/img1.jpg", "is_primary": true }
    ]
}
```

**Response (201):**
```json
{
    "success": true,
    "data": {
        "id": "uuid",
        "name": "T-Shirt",
        "sku": "TSHIRT001",
        ...
    }
}
```

### 4.3 Get Product

```
GET /products/{id}
```

**Response (200):**
```json
{
    "success": true,
    "data": {
        "id": "uuid",
        "name": "T-Shirt",
        "sku": "TSHIRT001",
        "description": "Cotton t-shirt",
        "cost_price": 50000,
        "selling_price": 89000,
        "status": "active",
        "variants": [
            {
                "id": "uuid",
                "name": "Red / M",
                "sku": "TSHIRT001-RED-M",
                "options": { "color": "Red", "size": "M" },
                "cost_price": 50000,
                "selling_price": 89000,
                "stock": [
                    { "warehouse_id": "uuid", "warehouse_name": "Main", "quantity": 50 }
                ]
            }
        ],
        "store_listings": [
            { "store_id": "uuid", "store_name": "TikTok Shop", "external_id": "12345", "status": "active" }
        ],
        "created_at": "2026-05-01T10:00:00Z"
    }
}
```

### 4.4 Update Product

```
PUT /products/{id}
```

**Request:** Same as create

### 4.5 Delete Product

```
DELETE /products/{id}
```

**Response (200):**
```json
{
    "success": true,
    "message": "Product deleted"
}
```

### 4.6 Product Variants

```
POST /products/{product_id}/variants
```

**Request:**
```json
{
    "name": "Red / M",
    "sku": "TSHIRT001-RED-M",
    "options": { "color": "Red", "size": "M" },
    "cost_price": 50000,
    "selling_price": 89000,
    "is_active": true
}
```

### 4.7 Bulk Update Inventory

```
POST /products/bulk-inventory
```

**Request:**
```json
{
    "items": [
        { "variant_id": "uuid", "warehouse_id": "uuid", "quantity": 100 },
        { "variant_id": "uuid2", "warehouse_id": "uuid", "quantity": 50 }
    ]
}
```

---

## 5. Inventory

### 5.1 List Inventory

```
GET /inventory
```

**Query Parameters:**
| Param | Type | Description |
|-------|------|-------------|
| variant_id | uuid | Filter by variant |
| warehouse_id | uuid | Filter by warehouse |
| low_stock | boolean | Show only low stock |
| search | string | Search by SKU/name |

**Response (200):**
```json
{
    "success": true,
    "data": [
        {
            "id": "uuid",
            "variant": {
                "id": "uuid",
                "name": "Red / M",
                "sku": "TSHIRT001-RED-M"
            },
            "warehouse": {
                "id": "uuid",
                "name": "Main Warehouse"
            },
            "quantity": 50,
            "reserved_quantity": 5,
            "available_quantity": 45,
            "reorder_level": 10,
            "is_low_stock": false
        }
    ]
}
```

### 5.2 Adjust Stock

```
POST /inventory/adjust
```

**Request:**
```json
{
    "variant_id": "uuid",
    "warehouse_id": "uuid",
    "adjustment": -10,
    "reason": "damaged",
    "notes": "Items damaged during shipping"
}
```

### 5.3 Get Valuation Report

```
GET /inventory/valuation
```

**Query Parameters:**
| Param | Type | Description |
|-------|------|-------------|
| warehouse_id | uuid | Filter by warehouse |
| date | date | Report date (default: today) |
| method | string | fifo, average |

**Response (200):**
```json
{
    "success": true,
    "data": {
        "date": "2026-05-07",
        "method": "average",
        "total_cost_value": 15000000,
        "total_retail_value": 25000000,
        "items": [
            {
                "variant_id": "uuid",
                "sku": "SKU001",
                "name": "Product Name",
                "quantity": 100,
                "unit_cost": 50000,
                "total_cost": 5000000,
                "unit_price": 89000,
                "total_retail": 8900000,
                "margin": 43.82
            }
        ]
    }
}
```

---

## 6. Orders

### 6.1 List Orders

```
GET /orders
```

**Query Parameters:**
| Param | Type | Description |
|-------|------|-------------|
| status | string | pending, confirmed, processing, shipped, delivered, cancelled |
| store_id | uuid | Filter by store |
| date_from | date | Start date |
| date_to | date | End date |
| search | string | Search order number, customer |

**Response (200):**
```json
{
    "success": true,
    "data": [
        {
            "id": "uuid",
            "order_number": "260001",
            "store": { "id": "uuid", "name": "TikTok Shop" },
            "status": "pending",
            "customer_name": "Nguyen Van A",
            "customer_phone": "0912345678",
            "total_amount": 350000,
            "items_count": 2,
            "order_date": "2026-05-07T10:30:00Z",
            "created_at": "2026-05-07T10:30:00Z"
        }
    ],
    "meta": { ... }
}
```

### 6.2 Create Order (Manual)

```
POST /orders
```

**Request:**
```json
{
    "customer_name": "Nguyen Van A",
    "customer_phone": "0912345678",
    "customer_email": "customer@email.com",
    "shipping_address": {
        "full_name": "Nguyen Van A",
        "phone": "0912345678",
        "address": "123 ABC Street",
        "ward": "Ward 1",
        "district": "District 1",
        "city": "Ho Chi Minh City"
    },
    "items": [
        {
            "variant_id": "uuid",
            "quantity": 2,
            "unit_price": 89000
        }
    ],
    "shipping_provider_id": "uuid",
    "shipping_amount": 30000,
    "discount_amount": 0,
    "notes": "Please wrap as gift"
}
```

**Response (201):**
```json
{
    "success": true,
    "data": {
        "id": "uuid",
        "order_number": "260002",
        "status": "pending",
        "total_amount": 208000,
        ...
    }
}
```

### 6.3 Get Order Detail

```
GET /orders/{id}
```

**Response (200):**
```json
{
    "success": true,
    "data": {
        "id": "uuid",
        "order_number": "260001",
        "store": { "id": "uuid", "name": "TikTok Shop" },
        "status": "processing",
        "customer": {
            "name": "Nguyen Van A",
            "phone": "0912345678",
            "email": "customer@email.com"
        },
        "shipping_address": { ... },
        "items": [
            {
                "id": "uuid",
                "product_name": "T-Shirt",
                "variant_name": "Red / M",
                "sku": "TSHIRT001-RED-M",
                "quantity": 2,
                "unit_price": 89000,
                "total_amount": 178000
            }
        ],
        "subtotal": 178000,
        "shipping_amount": 30000,
        "discount_amount": 0,
        "total_amount": 208000,
        "fulfillment": {
            "tracking_number": " shipping123",
            "tracking_url": "https://tracking.example.com/shipping123",
            "status": "shipped"
        },
        "timeline": [
            { "status": "pending", "created_at": "2026-05-07T10:30:00Z" },
            { "status": "processing", "created_at": "2026-05-07T11:00:00Z" }
        ],
        "created_at": "2026-05-07T10:30:00Z"
    }
}
```

### 6.4 Update Order Status

```
POST /orders/{id}/status
```

**Request:**
```json
{
    "status": "processing",
    "notes": "Processing order"
}
```

### 6.5 Cancel Order

```
POST /orders/{id}/cancel
```

**Request:**
```json
{
    "reason": "Customer requested cancellation",
    "restore_inventory": true
}
```

---

## 7. Stores

### 7.1 List Stores

```
GET /stores
```

**Response (200):**
```json
{
    "success": true,
    "data": [
        {
            "id": "uuid",
            "name": "Cửa hàng A",
            "type": "tiktok",
            "is_connected": true,
            "connection_status": "active",
            "is_active": true,
            "last_sync_at": "2026-05-07T10:00:00Z",
            "stats": {
                "total_orders": 156,
                "pending_orders": 5,
                "synced_products": 120
            },
            "connection": {
                "shop_id": "12345",
                "shop_name": "Cửa hàng A",
                "seller_id": "seller_001",
                "expires_at": "2026-05-07T12:00:00Z"
            }
        }
    ]
}
```

### 7.2 TikTok OAuth - Step 1: Get Authorization URL

```
GET /tiktok/auth
```

**Query Parameters:**
| Param | Type | Description |
|-------|------|-------------|
| store_id | integer | Optional - store ID for reconnect |

**Response (200):**
```json
{
    "success": true,
    "data": {
        "auth_url": "https://partner.tiktokshop.com/tp/api/auth/open?app_key=xxx&redirect_uri=https%3A%2F%2Fapp.cmbcore.com%2Fapi%2Fv1%2Ftiktok%2Fcallback&state=abc123&response_type=code",
        "state": "abc123"
    }
}
```

**Frontend Usage:**
```javascript
// 1. Get auth URL
const { data } = await api.get('/tiktok/auth');

// 2. Open popup window
const popup = window.open(data.auth_url, 'tiktok_auth', 'width=600,height=700');

// 3. Wait for popup to close
const timer = setInterval(() => {
  if (popup?.closed) {
    clearInterval(timer);
    // Refresh stores list
    refetchStores();
  }
}, 500);
```

### 7.3 TikTok OAuth - Step 2: Callback

```
GET /tiktok/callback
```

**Query Parameters:**
| Param | Type | Description |
|-------|------|-------------|
| code | string | Authorization code from TikTok |
| state | string | State token for CSRF verification |

**Response (302):** Redirect to frontend (popup closes automatically)

**Backend behavior:**
1. Verify `state` token
2. Exchange `code` for tokens via TikTok API
3. Save tokens to `store_connections` table
4. Return success to close popup

### 7.4 Connect Store (Legacy / Manual)

```
POST /stores
```

**Request:**
```json
{
    "type": "tiktok",
    "name": "My TikTok Shop"
}
```

**Response (201):**
```json
{
    "success": true,
    "data": {
        "id": "uuid",
        "name": "My TikTok Shop",
        "type": "tiktok",
        "is_connected": false
    }
}
```

### 7.5 Get Stores Connected to TikTok

```
GET /tiktok/shops/{store_id}
```

**Description:** Get list of shops that have been authorized via OAuth.

**Response (200):**
```json
{
    "success": true,
    "data": [
        {
            "shop_id": "12345",
            "shop_name": "Cửa hàng A",
            "region": "VN",
            "is_active": true
        }
    ]
}
```

**Prerequisite:** Store must be OAuth-connected.

### 7.6 Sync Store

```
POST /tiktok/sync/{store_id}
```

**Description:** Trigger manual sync for a store. Requires OAuth to be completed.

**Request:**
```json
{
    "type": "orders"
}
```

| type | Description |
|------|-------------|
| `orders` | Sync only orders |
| `products` | Sync only products |
| `inventory` | Sync only inventory |
| `all` | Sync everything |

**Response (202):**
```json
{
    "success": true,
    "message": "orders sync jobs dispatched",
    "data": {
        "job_id": "uuid"
    }
}
```

**Prerequisite:** Store must be OAuth-connected (`is_connected: true`).

### 7.7 Get Sync Status

```
GET /tiktok/status/{store_id}
```

**Response (200):**
```json
{
    "success": true,
    "data": {
        "connected": true,
        "token_valid": true,
        "needs_refresh": false,
        "last_sync": "2026-05-07T10:00:00Z",
        "capabilities": {
            "orders": { "list": true, "detail": true },
            "products": { "list": true, "detail": true },
            "inventory": { "get": true, "update": true }
        }
    }
}
```

**Error Response (400) - Not OAuth-connected:**
```json
{
    "success": false,
    "message": "Store not connected to TikTok",
    "error": "OAuth authorization required"
}
```

### 7.8 Test Connection

```
POST /tiktok/test/{store_id}
```

**Description:** Test the TikTok connection health.

**Response (200):**
```json
{
    "success": true,
    "data": {
        "connected": true,
        "connection_test": { "shops_fetched": 2 },
        "capabilities": { ... }
    }
}
```

### 7.9 Refresh Token

```
POST /tiktok/refresh/{store_id}
```

**Description:** Force refresh the access token.

### 7.10 Disconnect

```
POST /tiktok/disconnect/{store_id}
```

**Description:** Revoke TikTok authorization and disconnect the store.

---

## 8. Warehouses

### 8.1 List Warehouses

```
GET /warehouses
```

### 8.2 Create Warehouse

```
POST /warehouses
```

**Request:**
```json
{
    "name": "Main Warehouse",
    "code": "MAIN",
    "address": "123 ABC Street",
    "city": "Ho Chi Minh City",
    "is_default": true
}
```

---

## 9. Webhooks

### 9.1 TikTok Webhook

```
POST /webhooks/tiktok
```

**Headers:**
- `X-TikTok-Signature`: HMAC signature

**Payload Example (Order Created):**
```json
{
    "event": "order.created",
    "shop_id": "shop123",
    "order_id": "order456",
    "data": {
        "order_number": "TT260001",
        "status": "pending",
        "total_amount": 350000,
        ...
    },
    "timestamp": 1715070600
}
```

---

## 10. Error Responses

### 10.1 Standard Error Format

```json
{
    "success": false,
    "error": {
        "code": "VALIDATION_ERROR",
        "message": "Validation failed",
        "details": [
            {
                "field": "email",
                "message": "The email field is required."
            }
        ]
    }
}
```

### 10.2 HTTP Status Codes

| Code | Description |
|------|-------------|
| 200 | Success |
| 201 | Created |
| 202 | Accepted (async processing) |
| 400 | Bad Request |
| 401 | Unauthorized |
| 403 | Forbidden |
| 404 | Not Found |
| 422 | Validation Error |
| 429 | Too Many Requests |
| 500 | Internal Server Error |

---

## 11. Rate Limiting

| Plan | Requests/minute | Requests/day |
|------|-----------------|--------------|
| Free | 60 | 1000 |
| Pro | 300 | 10000 |
| Enterprise | 1000 | Unlimited |

---

**Document Version:** 1.1.0
**Last Updated:** 2026-05-08
