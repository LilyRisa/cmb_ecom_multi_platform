# Module: Inventory Management

## 1. Overview

This module handles stock tracking, warehouse management, stock adjustments, and inventory valuation.

---

## 2. Key Concepts

### 2.1 Inventory Model

```
Inventory Record = Variant + Warehouse
- Each variant can have stock in multiple warehouses
- Stock is tracked as: quantity, reserved_quantity
- Available = quantity - reserved_quantity
```

### 2.2 Warehouse Model

```
Tenant can have multiple warehouses:
- Main Warehouse (default)
- Secondary Warehouse
- Dropship Warehouse
```

---

## 3. Features

### 3.1 Warehouse Management

| Feature | Description |
|---------|-------------|
| CRUD Warehouse | Create, read, update warehouses |
| Set Default | Mark one warehouse as default |
| Address Management | Store warehouse address |

### 3.2 Stock Tracking

| Feature | Description |
|---------|-------------|
| Real-time Stock | Current stock levels |
| Reserved Stock | Stock allocated to pending orders |
| Available Stock | quantity - reserved |
| Low Stock Alert | Configurable threshold |

### 3.3 Stock Adjustments

| Type | Description |
|------|-------------|
| `addition` | Add stock manually |
| `reduction` | Remove stock manually |
| `damage` | Mark as damaged |
| `return` | Returned by customer |
| `transfer` | Transfer between warehouses |
| `sync` | Sync from external source |
| `order` | Order deduction |
| `order_cancel` | Restore on order cancel |

---

## 4. Inventory Service

### 4.1 Core Methods

```php
class InventoryService
{
    // Get current stock
    public function getStock(Variant $variant, Warehouse $warehouse): Inventory;
    
    // Get total stock across warehouses
    public function getTotalStock(Variant $variant): int;
    
    // Get available stock (excluding reserved)
    public function getAvailableStock(Variant $variant, Warehouse $warehouse): int;
    
    // Adjust stock with reason
    public function adjustStock(
        Variant $variant,
        Warehouse $warehouse,
        int $quantity,
        string $type,
        ?string $reason = null,
        ?string $notes = null
    ): InventoryMovement;
    
    // Reserve stock for order
    public function reserveStock(
        Variant $variant,
        Warehouse $warehouse,
        int $quantity,
        string $orderId
    ): void;
    
    // Release reserved stock
    public function releaseStock(
        Variant $variant,
        Warehouse $warehouse,
        int $quantity,
        string $orderId
    ): void;
    
    // Get low stock items
    public function getLowStockItems(Tenant $tenant): Collection;
    
    // Check if stock is available
    public function hasStock(Variant $variant, Warehouse $warehouse, int $quantity): bool;
}
```

### 4.2 Stock Deduction Flow

```mermaid
sequenceDiagram
    participant OrderService
    participant InventoryService
    participant Warehouse

    OrderService->>InventoryService: reserveStock(variant, qty, orderId)
    InventoryService->>InventoryService: Check available stock
    alt Stock Available
        InventoryService->>Warehouse: quantity -= qty
        InventoryService->>Warehouse: reserved_quantity += qty
        InventoryService->>OrderService: Success
    else Insufficient Stock
        InventoryService->>OrderService: InsufficientStockException
    end

    Note over OrderService,InventoryService: When order ships
    OrderService->>InventoryService: commitStock(orderId)
    InventoryService->>Warehouse: reserved_quantity -= qty
    InventoryService->>Warehouse: quantity -= qty
```

---

## 5. API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/inventory` | List inventory levels |
| GET | `/inventory/summary` | Inventory summary stats |
| GET | `/inventory/low-stock` | Low stock alerts |
| POST | `/inventory/adjust` | Adjust stock |
| GET | `/inventory/movements` | Stock movement history |
| GET | `/warehouses` | List warehouses |
| POST | `/warehouses` | Create warehouse |
| GET | `/warehouses/{id}` | Get warehouse |
| PUT | `/warehouses/{id}` | Update warehouse |
| DELETE | `/warehouses/{id}` | Delete warehouse |

---

## 6. Data Models

### 6.1 Inventory Model

```php
class Inventory extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'variant_id', 'warehouse_id',
        'quantity', 'reserved_quantity',
        'reorder_level', 'low_stock_threshold'
    ];

    public function variant(): BelongsTo;
    public function warehouse(): BelongsTo;

    public function getAvailableAttribute(): int
    {
        return $this->quantity - $this->reserved_quantity;
    }

    public function getIsLowStockAttribute(): bool
    {
        return $this->quantity <= $this->low_stock_threshold;
    }
}
```

### 6.2 InventoryMovement Model

```php
class InventoryMovement extends Model
{
    protected $fillable = [
        'variant_id', 'warehouse_id', 'type',
        'quantity_before', 'quantity_change', 'quantity_after',
        'reference_id', 'reference_type',
        'reason', 'notes', 'created_by'
    ];

    public const TYPES = [
        'addition', 'reduction', 'damage',
        'return', 'transfer', 'sync',
        'order', 'order_cancel'
    ];
}
```

---

## 7. Business Rules

1. **Stock cannot be negative**
2. **Reserved cannot exceed quantity**
3. **Deleting warehouse requires reassigning inventory**
4. **Order cancellation restores stock**
5. **Low stock alerts are triggered on update**

---

## 8. Events

| Event | Trigger | Action |
|-------|---------|--------|
| `LowStockAlert` | Stock <= threshold | Send notification |
| `StockUpdated` | Any stock change | Update caches |
| `StockReserved` | Reserve for order | Log movement |
| `StockReleased` | Cancel order | Log movement |

---

## 9. Acceptance Criteria

- [ ] View stock levels per variant/warehouse
- [ ] Adjust stock with reason
- [ ] View stock movement history
- [ ] Set low stock thresholds
- [ ] Receive low stock alerts
- [ ] Reserve stock for orders
- [ ] Release stock on order cancel
- [ ] Transfer stock between warehouses
- [ ] CRUD warehouses

---

**Document Version:** 1.0.0
**Last Updated:** 2026-05-07
