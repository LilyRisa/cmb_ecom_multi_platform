# Module: Pricing Engine

## 1. Overview

This module handles inventory valuation, cost calculation, profit margin analysis, and pricing rule management. It provides tools for sellers to set competitive prices, track costs, and maximize profitability across multiple sales channels.

---

## 2. Key Concepts

### 2.1 Price Types

| Type | Description | Example |
|------|-------------|---------|
| `cost_price` | Base cost from supplier | 50,000 VND |
| `selling_price` | Default selling price | 89,000 VND |
| `wholesale_price` | Price for bulk/reseller | 75,000 VND |
| `special_price` | Promotional price | 79,000 VND |
| `min_price` | Minimum allowed price | 60,000 VND |
| `max_price` | Maximum recommended price | 120,000 VND |

### 2.2 Margin & Markup

```
Markup = (Selling Price - Cost Price) / Cost Price × 100
      = (89,000 - 50,000) / 50,000 × 100 = 78%

Margin = (Selling Price - Cost Price) / Selling Price × 100
       = (89,000 - 50,000) / 89,000 × 100 = 43.82%
```

### 2.3 Valuation Methods

| Method | Description | Best For |
|--------|-------------|----------|
| `FIFO` | First In, First Out | Products with expiry dates |
| `LIFO` | Last In, First Out | Inflationary periods |
| `AVERAGE` | Weighted average cost | General inventory |

---

## 3. Features

### 3.1 Cost Management

| Feature | Description |
|---------|-------------|
| Cost Price per Variant | Track base cost per product variant |
| Batch Costs | Track cost by purchase batch |
| Auto-Update on Purchase | Update cost when new stock purchased |
| Supplier Cost History | Track cost changes over time |
| Landed Cost Calculation | Include shipping, duties, handling |

### 3.2 Pricing Rules

| Feature | Description |
|---------|-------------|
| Base Price | Default selling price |
| Markup Calculation | % above cost price |
| Margin Target | Target profit margin |
| Min/Max Price | Price boundaries |
| Tiered Pricing | Volume-based discounts |
| Channel Pricing | Different prices per platform |
| Promotional Pricing | Time-limited discounts |
| Bundle Pricing | Discount for product bundles |

### 3.3 Platform Pricing

| Platform | Features |
|----------|----------|
| TikTok Shop | Match competitor, platform fees |
| Shopee | Flash sale, voucher support |
| Lazada | Tiered pricing, Lalamove integration |

### 3.4 Valuation Reports

| Report | Description |
|--------|-------------|
| Stock Valuation | Current inventory value |
| Cost Breakdown | Cost by product/category |
| Margin Report | Profit margin analysis |
| Price History | Price change tracking |
| Competitor Analysis | Market price comparison |

---

## 4. Data Models

### 4.1 ProductPricing Model

```php
class ProductPricing extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'product_variant_id',
        'cost_price',
        'selling_price',
        'wholesale_price',
        'special_price',
        'special_price_start',
        'special_price_end',
        'min_price',
        'max_price',
        'margin_target',
        'markup_percent',
    ];

    protected $casts = [
        'cost_price' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'wholesale_price' => 'decimal:2',
        'special_price' => 'decimal:2',
        'special_price_start' => 'datetime',
        'special_price_end' => 'datetime',
        'min_price' => 'decimal:2',
        'max_price' => 'decimal:2',
        'margin_target' => 'decimal:2',
        'markup_percent' => 'decimal:2',
    ];

    public function variant(): BelongsTo;
}
```

### 4.2 PricingRule Model

```php
class PricingRule extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'name',
        'type', // 'markup', 'margin', 'tiered', 'channel', 'bundle'
        'conditions', // JSON
        'actions', // JSON
        'priority',
        'is_active',
        'starts_at',
        'ends_at',
    ];

    protected $casts = [
        'conditions' => 'array',
        'actions' => 'array',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public const TYPE_MARKUP = 'markup';
    public const TYPE_MARGIN = 'margin';
    public const TYPE_TIERED = 'tiered';
    public const TYPE_CHANNEL = 'channel';
    public const TYPE_BUNDLE = 'bundle';

    public function appliesTo(Variant $variant): bool;
}
```

### 4.3 TieredPricing Model

```php
class TieredPricing extends Model
{
    protected $fillable = [
        'product_variant_id',
        'min_quantity',
        'max_quantity',
        'price',
        'discount_percent',
    ];

    public function variant(): BelongsTo;
}
```

### 4.4 PriceHistory Model

```php
class PriceHistory extends Model
{
    protected $fillable = [
        'product_variant_id',
        'price_type',
        'old_price',
        'new_price',
        'changed_by',
        'reason',
    ];

    public const TYPE_COST = 'cost';
    public const TYPE_SELLING = 'selling';
    public const TYPE_WHOLESALE = 'wholesale';
}
```

---

## 5. Pricing Service

### 5.1 Core Methods

```php
class PricingService
{
    // Get effective selling price (considering special pricing)
    public function getSellingPrice(Variant $variant): PriceInfo;

    // Calculate selling price from cost + markup/margin
    public function calculatePrice(
        float $costPrice,
        ?float $markupPercent = null,
        ?float $targetMargin = null
    ): float;

    // Get bulk/tiered price
    public function getTieredPrice(Variant $variant, int $quantity): float;

    // Get price for specific platform
    public function getPlatformPrice(Variant $variant, string $platform): float;

    // Apply pricing rules
    public function applyRules(Variant $variant, array $context): PriceInfo;

    // Calculate margin
    public function getMargin(Product $product): MarginInfo
    {
        return [
            'cost_price' => $product->cost_price,
            'selling_price' => $product->selling_price,
            'gross_profit' => $product->selling_price - $product->cost_price,
            'margin_percent' => $this->calculateMarginPercent(
                $product->selling_price,
                $product->cost_price
            ),
        ];
    }

    // Update cost price
    public function updateCostPrice(
        Variant $variant,
        float $newCost,
        ?string $reason = null
    ): ProductPricing;

    // Update selling price
    public function updateSellingPrice(
        Variant $variant,
        float $newPrice,
        ?string $reason = null
    ): ProductPricing;
}
```

### 5.2 Inventory Valuation Service

```php
class InventoryValuationService
{
    // Get average cost for variant
    public function getAverageCost(Variant $variant, ?Warehouse $warehouse = null): float;

    // Get FIFO cost for quantity
    public function getFIFOCost(Variant $variant, int $quantity): float;

    // Calculate total inventory value
    public function getTotalValue(Tenant $tenant, ?Warehouse $warehouse = null): float;

    // Generate valuation report
    public function generateValuationReport(
        Tenant $tenant,
        ?Warehouse $warehouse = null,
        ?DateTime $date = null,
        string $method = 'average'
    ): ValuationReport;

    // Generate margin report
    public function generateMarginReport(Tenant $tenant): MarginReport;

    // Calculate landed cost (including shipping, duties)
    public function calculateLandedCost(
        float $unitCost,
        float $shippingCost,
        float $handlingCost,
        float $dutiesPercent
    ): float;
}
```

### 5.3 Tiered Pricing Algorithm

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    TIERED PRICING FLOW                                              │
└─────────────────────────────────────────────────────────────────────────────┘

Input: Variant, Quantity
Output: Unit Price, Discount

1. Get tiered pricing rules for variant
   Rule: [
     {min: 1, max: 10, price: 89,000},
     {min: 11, max: 50, price: 85,000},
     {min: 51, max: 100, price: 80,000},
     {min: 101, max: null, price: 75,000},
   ]

2. Find matching tier
   If quantity = 25 → tier {min: 11, max: 50, price: 85,000}

3. Calculate
   Unit Price = 85,000
   Discount = 89,000 - 85,000 = 4,000 (4.49%)
   Total = 85,000 × 25 = 2,125,000

4. Return PriceInfo
   {
     unit_price: 85,000,
     quantity: 25,
     subtotal: 2,125,000,
     discount_per_unit: 4,000,
     discount_percent: 4.49,
     tier_name: "11-50 units"
   }
```

---

## 6. API Endpoints

### 6.1 Pricing

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/products/{id}/pricing` | Get pricing info |
| PUT | `/products/{id}/pricing` | Update pricing |
| POST | `/products/calculate-price` | Calculate selling price |
| GET | `/products/pricing/bulk` | Bulk pricing info |

### 6.2 Pricing Rules

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/pricing-rules` | List pricing rules |
| POST | `/pricing-rules` | Create rule |
| PUT | `/pricing-rules/{id}` | Update rule |
| DELETE | `/pricing-rules/{id}` | Delete rule |
| PUT | `/pricing-rules/{id}/toggle` | Enable/disable |

### 6.3 Tiered Pricing

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/products/{id}/tiered-pricing` | Get tiered pricing |
| PUT | `/products/{id}/tiered-pricing` | Update tiered pricing |

### 6.4 Valuation Reports

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/inventory/valuation` | Get valuation report |
| GET | `/inventory/valuation/export` | Export valuation |
| GET | `/products/margins` | Get margin report |
| GET | `/reports/profit-loss` | Profit/loss report |
| GET | `/reports/price-history` | Price change history |

---

## 7. Business Rules

### 7.1 Price Constraints

1. **Selling Price cannot be negative**
2. **Selling Price must be >= Cost Price** (warn if not)
3. **Selling Price must be between Min and Max Price** (if set)
4. **Min Price must be >= Cost Price**
5. **Max Price must be > Min Price**
6. **Special Price must be between Min and Max Price**

### 7.2 Cost Updates

1. **Auto-update on purchase:** When inventory added with new cost, prompt to update cost_price
2. **Batch cost tracking:** Store purchase batch with cost for FIFO calculation
3. **Cost history:** All cost changes are logged for audit

### 7.3 Pricing Rules Priority

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    PRICING RULE PRIORITY                                            │
└─────────────────────────────────────────────────────────────────────────────┘

Priority 1: Special Pricing (active special price takes precedence)
Priority 2: Pricing Rules (channel-specific, bundle, tiered)
Priority 3: Base Selling Price
Priority 4: Calculated Price (cost + markup/margin)
```

### 7.4 Sync to Platforms

1. **Auto-sync prices:** When selling_price changes, optionally sync to platforms
2. **Platform-specific adjustments:** Add platform fees, adjust for competitiveness
3. **Price floor/ceiling:** Respect platform min/max price requirements
4. **Sync conflict resolution:** Platform price vs internal price → log & alert

---

## 8. Valuation Report Structure

```json
{
    "report_type": "inventory_valuation",
    "date": "2026-05-08",
    "method": "average",
    "warehouse_id": null,
    "summary": {
        "total_items": 150,
        "total_quantity": 5000,
        "total_cost_value": 250000000,
        "total_retail_value": 400000000,
        "expected_profit": 150000000,
        "average_margin": 37.5
    },
    "by_category": [
        {
            "category": "Clothing",
            "items": 45,
            "quantity": 1200,
            "cost_value": 60000000,
            "retail_value": 95000000,
            "margin": 36.84
        }
    ],
    "items": [
        {
            "variant_id": "uuid",
            "sku": "SKU001",
            "name": "T-Shirt Red / M",
            "category": "Clothing",
            "quantity": 100,
            "unit_cost": 50000,
            "total_cost": 5000000,
            "unit_price": 89000,
            "total_retail": 8900000,
            "margin": 43.82
        }
    ]
}
```

---

## 9. Margin Report Structure

```json
{
    "report_type": "margin_analysis",
    "date": "2026-05-08",
    "period": {
        "from": "2026-05-01",
        "to": "2026-05-08"
    },
    "summary": {
        "total_revenue": 500000000,
        "total_cost": 320000000,
        "total_profit": 180000000,
        "overall_margin": 36.0
    },
    "top_margin_products": [
        {
            "variant_id": "uuid",
            "sku": "SKU001",
            "name": "Product A",
            "margin": 58.5,
            "quantity_sold": 100
        }
    ],
    "low_margin_products": [
        {
            "variant_id": "uuid",
            "sku": "SKU002",
            "name": "Product B",
            "margin": 12.3,
            "quantity_sold": 500
        }
    ],
    "below_min_margin_products": [
        {
            "sku": "SKU003",
            "name": "Product C",
            "margin": 5.0,
            "min_margin": 15.0
        }
    ]
}
```

---

## 10. Performance Considerations

### 10.1 Caching Strategy

```php
// Cache pricing for frequently accessed products
Cache::tags(['pricing', "tenant:{$tenantId}"])->remember(
    "variant:{$variantId}:price",
    300, // 5 minutes
    fn() => $this->getSellingPrice($variant)
);

// Invalidate on price update
Cache::tags(['pricing', "tenant:{$tenantId}"])->forget("variant:{$variantId}:price");
```

### 10.2 Bulk Operations

```php
// Efficient bulk price calculation
public function calculateBulkPrices(array $variantIds): Collection
{
    return Cache::tags(['pricing'])
        ->rememberMultiple(
            collect($variantIds)->map(fn($id) => "variant:{$id}:price"),
            300
        );
}
```

---

## 11. Events

| Event | Trigger | Actions |
|-------|---------|---------|
| `CostPriceUpdated` | Cost price changed | Log history, notify if margin affected |
| `SellingPriceUpdated` | Selling price changed | Sync to platforms, log history |
| `SpecialPriceActivated` | Special price started | Notify relevant users |
| `SpecialPriceExpired` | Special price ended | Revert to normal price |
| `MarginBelowThreshold` | Margin < minimum | Alert admin |

---

## 12. Risks & Edge Cases

### 12.1 Potential Issues

| Risk | Impact | Mitigation |
|------|--------|-------------|
| Price below cost | Financial loss | Enforce min_price validation |
| Stale cached prices | Incorrect pricing | Short TTL, cache invalidation on update |
| Bulk update errors | Wrong prices for many products | Transaction + rollback, audit log |
| Currency mismatch | Wrong calculations | Consistent currency handling |
| Tiered pricing gap | No price for qty range | Validation to prevent gaps |

### 12.2 Validation Rules

```php
// Price validation
[
    'selling_price' => 'required|numeric|min:0',
    'selling_price' => 'gte:cost_price', // Selling >= Cost
    'selling_price' => 'lte:max_price', // Selling <= Max (if set)
    'selling_price' => 'gte:min_price', // Selling >= Min (if set)
    'min_price' => 'nullable|numeric|lte:selling_price',
    'cost_price' => 'nullable|numeric|min:0',
]
```

---

## 13. Acceptance Criteria

### Cost Management
- [ ] Track cost price per variant
- [ ] Store cost history
- [ ] Support batch costs for FIFO
- [ ] Calculate landed cost

### Pricing
- [ ] Calculate selling price from cost + markup
- [ ] Calculate selling price from cost + margin target
- [ ] Apply tiered pricing based on quantity
- [ ] Handle special promotional pricing
- [ ] Respect min/max price boundaries

### Valuation
- [ ] Calculate average cost
- [ ] Calculate FIFO cost
- [ ] Generate stock valuation report
- [ ] Calculate profit margins
- [ ] Export valuation reports

### Platform Integration
- [ ] Platform-specific pricing adjustments
- [ ] Auto-sync prices to platforms
- [ ] Handle sync conflicts

### Reports
- [ ] Margin analysis report
- [ ] Price history tracking
- [ ] Below-threshold margin alerts

---

## 14. Related Documents

- [SPEC-product.md](./SPEC-product.md) - Product pricing fields
- [SPEC-inventory.md](./SPEC-inventory.md) - Inventory valuation
- [DATABASE.md](../DATABASE.md) - Pricing tables schema

---

**Document Version:** 1.1.0
**Last Updated:** 2026-05-08
