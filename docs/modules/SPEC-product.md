# Module: Product Management

## 1. Overview

This module handles product management including CRUD operations, variants, images, and multi-channel listing synchronization.

---

## 2. Product Structure

### 2.1 Product vs Variant

```
Product (Parent)
├── name: "T-Shirt"
├── sku: "TSHIRT001"
├── description: "..."
└── variants (Children)
    ├── Variant 1: "Red / M", sku: "TSHIRT001-RED-M"
    ├── Variant 2: "Red / L", sku: "TSHIRT001-RED-L"
    ├── Variant 3: "Blue / M", sku: "TSHIRT001-BLUE-M"
    └── Variant 4: "Blue / L", sku: "TSHIRT001-BLUE-L"
```

### 2.2 Variant Options

```json
{
    "options": {
        "color": "Red",
        "size": "M",
        "material": "Cotton"
    }
}
```

---

## 3. Features

### 3.1 Product Management

| Feature | Description |
|---------|-------------|
| Create Product | Add products with variants |
| Update Product | Edit product details |
| Delete Product | Soft delete products |
| Duplicate Product | Clone existing product |
| Bulk Import | Import via CSV/Excel |
| Bulk Export | Export to CSV/Excel |
| Image Upload | Multi-image upload with reorder |

### 3.2 Variant Management

| Feature | Description |
|---------|-------------|
| Add Variant | Create new variant combination |
| Edit Variant | Update variant details |
| Delete Variant | Remove variant |
| Generate Variants | Auto-generate from options |

### 3.3 Store Listing

| Feature | Description |
|---------|-------------|
| Assign to Store | Link product to marketplace |
| Sync Status | Track sync state |
| Bulk Sync | Sync multiple products |

---

## 4. Data Models

### 4.1 Product Model

```php
class Product extends Model
{
    use BelongsToTenant, SoftDeletes, HasFactory;

    protected $fillable = [
        'name', 'sku', 'description',
        'cost_price', 'selling_price',
        'status', 'category', 'weight',
        'attributes', 'tags'
    ];

    protected $casts = [
        'attributes' => 'array',
        'tags' => 'array',
        'cost_price' => 'decimal:2',
        'selling_price' => 'decimal:2',
    ];

    public function variants(): HasMany;
    public function images(): HasMany;
    public function storeListings(): HasMany;
}
```

### 4.2 ProductVariant Model

```php
class ProductVariant extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'product_id', 'name', 'sku', 'barcode',
        'cost_price', 'selling_price', 'weight',
        'options', 'is_active'
    ];

    protected $casts = [
        'options' => 'array',
        'cost_price' => 'decimal:2',
        'selling_price' => 'decimal:2',
    ];

    public function product(): BelongsTo;
    public function inventory(): HasMany;
}
```

---

## 5. API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/products` | List products (paginated) |
| POST | `/products` | Create product |
| GET | `/products/{id}` | Get product detail |
| PUT | `/products/{id}` | Update product |
| DELETE | `/products/{id}` | Delete product |
| POST | `/products/{id}/variants` | Add variant |
| PUT | `/products/{id}/variants/{vid}` | Update variant |
| DELETE | `/products/{id}/variants/{vid}` | Delete variant |
| POST | `/products/{id}/images` | Upload images |
| DELETE | `/products/{id}/images/{img_id}` | Delete image |
| POST | `/products/bulk-import` | Bulk import |
| GET | `/products/export` | Export products |
| POST | `/products/{id}/duplicate` | Duplicate product |

---

## 6. Validation Rules

### 6.1 Create Product

```php
[
    'name' => 'required|string|max:500',
    'sku' => 'nullable|string|max:100|unique:products,sku',
    'description' => 'nullable|string',
    'cost_price' => 'nullable|numeric|min:0',
    'selling_price' => 'nullable|numeric|min:0',
    'status' => 'in:draft,active,archived',
    'category' => 'nullable|string|max:255',
    'weight' => 'nullable|numeric|min:0',
]
```

### 6.2 Create Variant

```php
[
    'name' => 'required|string|max:255',
    'sku' => 'nullable|string|max:100|unique:product_variants,sku',
    'options' => 'required|array',
    'options.*' => 'string',
    'cost_price' => 'nullable|numeric|min:0',
    'selling_price' => 'nullable|numeric|min:0',
]
```

---

## 7. Business Rules

1. **SKU Generation**: Auto-generate SKU if not provided
2. **Variant Name**: Auto-generate from options (e.g., "Red / M")
3. **Price Inheritance**: Variant inherits product price if not set
4. **Stock Tracking**: Stock is tracked at variant level only
5. **Soft Delete**: Products and variants are soft-deleted
6. **Status Cascade**: Changing product status affects variants

---

## 8. File Structure

```
app/
├── Http/
│   ├── Controllers/Api/Product/
│   │   ├── ProductController.php
│   │   ├── ProductVariantController.php
│   │   └── ProductImageController.php
│   └── Requests/Product/
│       ├── StoreProductRequest.php
│       └── UpdateProductRequest.php
├── Models/
│   ├── Product.php
│   ├── ProductVariant.php
│   └── ProductImage.php
├── Services/
│   └── Product/
│       ├── ProductService.php
│       ├── ProductPricingService.php
│       └── ProductSyncService.php
├── Repositories/
│   └── ProductRepository.php
└── Observers/
    └── ProductObserver.php
```

---

## 9. Acceptance Criteria

- [ ] Create product with basic info
- [ ] Add/edit/delete variants
- [ ] Upload multiple product images
- [ ] Set primary image
- [ ] Search products by name/SKU
- [ ] Filter products by status/category
- [ ] Bulk import products from CSV
- [ ] Export products to CSV
- [ ] Duplicate product
- [ ] Assign product to stores
- [ ] Auto-generate variant combinations

---

**Document Version:** 1.0.0
**Last Updated:** 2026-05-07
