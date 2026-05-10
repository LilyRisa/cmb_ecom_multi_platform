# Database Schema

## 1. Overview

This document describes the database schema for the Multi-channel SaaS E-commerce platform using PostgreSQL with multi-tenant support.

### 1.1 Design Principles

- **Multi-tenancy:** All tenant-specific tables include `tenant_id` column
- **Soft Deletes:** Critical tables use soft deletes for data recovery
- **UUID Primary Keys:** All tables use UUID for secure, distributed-friendly IDs
- **Timestamps:** All tables include `created_at`, `updated_at`
- **Audit Trail:** Key tables include `created_by`, `updated_by`

---

## 2. Entity Relationship Diagram

```mermaid
erDiagram
    TENANTS {
        uuid id PK
        string name
        string slug
        string domain
        jsonb settings
        boolean is_active
        timestamp trial_ends_at
        timestamp created_at
        timestamp updated_at
    }

    USERS {
        uuid id PK
        uuid tenant_id FK
        string email
        string password
        string name
        string role
        jsonb preferences
        timestamp last_login_at
        timestamp created_at
        timestamp updated_at
    }

    STORES {
        uuid id PK
        uuid tenant_id FK
        string name
        string type
        jsonb credentials
        jsonb settings
        boolean is_active
        timestamp last_sync_at
        timestamp created_at
        timestamp updated_at
    }

    STORE_CONNECTIONS {
        uuid id PK
        uuid store_id FK
        string status
        jsonb access_token
        timestamp expires_at
        timestamp created_at
        timestamp updated_at
    }

    WAREHOUSES {
        uuid id PK
        uuid tenant_id FK
        string name
        string address
        boolean is_default
        boolean is_active
        timestamp created_at
        timestamp updated_at
    }

    PRODUCTS {
        uuid id PK
        uuid tenant_id FK
        string name
        string sku
        text description
        decimal cost_price
        decimal selling_price
        string status
        jsonb attributes
        uuid created_by FK
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at
    }

    PRODUCT_VARIANTS {
        uuid id PK
        uuid product_id FK
        string name
        string sku
        string barcode
        decimal cost_price
        decimal selling_price
        decimal weight
        jsonb options
        boolean is_active
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at
    }

    PRODUCT_IMAGES {
        uuid id PK
        uuid product_id FK
        string url
        string alt_text
        integer position
        boolean is_primary
        timestamp created_at
    }

    PRODUCT_STORE_LISTINGS {
        uuid id PK
        uuid product_id FK
        uuid variant_id FK
        uuid store_id FK
        string external_id
        string external_url
        string status
        timestamp synced_at
        timestamp created_at
        timestamp updated_at
    }

    INVENTORY {
        uuid id PK
        uuid tenant_id FK
        uuid variant_id FK
        uuid warehouse_id FK
        integer quantity
        integer reserved_quantity
        integer reorder_level
        timestamp created_at
        timestamp updated_at
    }

    INVENTORY_MOVEMENTS {
        uuid id PK
        uuid tenant_id FK
        uuid variant_id FK
        uuid warehouse_id FK
        string type
        integer quantity_before
        integer quantity_change
        integer quantity_after
        uuid reference_id
        string reference_type
        string reason
        uuid created_by FK
        timestamp created_at
    }

    ORDERS {
        uuid id PK
        uuid tenant_id FK
        string order_number
        uuid store_id FK "nullable for manual orders"
        string store_order_id "nullable"
        string status
        decimal subtotal
        decimal discount_amount
        decimal shipping_amount
        decimal tax_amount
        decimal total_amount
        string customer_name
        string customer_email
        string customer_phone
        jsonb shipping_address
        jsonb billing_address
        string notes
        uuid created_by FK
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at
    }

    ORDER_ITEMS {
        uuid id PK
        uuid order_id FK
        uuid variant_id FK
        string product_name
        string variant_name
        string sku
        decimal unit_price
        integer quantity
        decimal discount_amount
        decimal total_amount
        timestamp created_at
    }

    ORDER_STATUS_HISTORY {
        uuid id PK
        uuid order_id FK
        string from_status
        string to_status
        jsonb metadata
        uuid created_by FK
        timestamp created_at
    }

    SHIPPING_PROVIDERS {
        uuid id PK
        string name
        string code
        jsonb settings
        boolean is_active
        timestamp created_at
    }

    FULFILLMENTS {
        uuid id PK
        uuid order_id FK
        uuid shipping_provider_id FK
        string tracking_number
        string tracking_url
        string status
        jsonb metadata
        timestamp shipped_at
        timestamp delivered_at
        timestamp created_at
    }

    INTEGRATION_LOGS {
        uuid id PK
        uuid tenant_id FK
        uuid store_id FK
        string event_type
        string direction
        jsonb payload
        integer status_code
        text response
        timestamp created_at
    }

    NOTIFICATIONS {
        uuid id PK
        uuid tenant_id FK
        uuid user_id FK
        string type
        string title
        text message
        jsonb data
        boolean is_read
        timestamp read_at
        timestamp created_at
    }

    TENANTS ||--o{ USERS : has
    TENANTS ||--o{ STORES : has
    TENANTS ||--o{ WAREHOUSES : has
    TENANTS ||--o{ PRODUCTS : has
    TENANTS ||--o{ INVENTORY : tracks
    TENANTS ||--o{ INVENTORY_MOVEMENTS : logs
    TENANTS ||--o{ ORDERS : has
    TENANTS ||--o{ INTEGRATION_LOGS : logs
    TENANTS ||--o{ NOTIFICATIONS : sends

    USERS ||--o{ ORDERS : creates
    USERS ||--o{ INVENTORY_MOVEMENTS : creates
    USERS ||--o{ NOTIFICATIONS : receives

    STORES ||--o{ STORE_CONNECTIONS : has
    STORES ||--o{ PRODUCT_STORE_LISTINGS : has
    STORES ||--o{ ORDERS : receives

    PRODUCTS ||--o{ PRODUCT_VARIANTS : has
    PRODUCTS ||--o{ PRODUCT_IMAGES : has
    PRODUCTS ||--o{ PRODUCT_STORE_LISTINGS : has

    PRODUCT_VARIANTS ||--o{ INVENTORY : tracked
    PRODUCT_VARIANTS ||--o{ INVENTORY_MOVEMENTS : moves
    PRODUCT_VARIANTS ||--o{ ORDER_ITEMS : in

    WAREHOUSES ||--o{ INVENTORY : holds

    ORDERS ||--o{ ORDER_ITEMS : contains
    ORDERS ||--o{ ORDER_STATUS_HISTORY : tracks
    ORDERS ||--o{ FULFILLMENTS : ships

    SHIPPING_PROVIDERS ||--o{ FULFILLMENTS : used_in
```

---

## 3. Table Definitions

### 3.1 Tenants Table

```sql
CREATE TABLE tenants (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    name VARCHAR(255) NOT NULL,
    slug VARCHAR(100) UNIQUE NOT NULL,
    domain VARCHAR(255) UNIQUE,
    settings JSONB DEFAULT '{}',
    is_active BOOLEAN DEFAULT true,
    trial_ends_at TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_tenants_slug ON tenants(slug);
CREATE INDEX idx_tenants_domain ON tenants(domain);
```

### 3.2 Users Table

```sql
CREATE TABLE users (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id UUID NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    email VARCHAR(255) NOT NULL,
    password VARCHAR(255),
    name VARCHAR(255) NOT NULL,
    role VARCHAR(50) DEFAULT 'staff',
    avatar_url VARCHAR(500),
    preferences JSONB DEFAULT '{}',
    email_verified_at TIMESTAMP,
    last_login_at TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    UNIQUE(tenant_id, email)
);

CREATE INDEX idx_users_tenant_id ON users(tenant_id);
CREATE INDEX idx_users_email ON users(email);
```

### 3.3 Stores Table

```sql
CREATE TABLE stores (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id UUID NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    name VARCHAR(255) NOT NULL,
    type VARCHAR(50) NOT NULL, -- 'tiktok', 'shopee', 'lazada', 'manual'
    credentials JSONB DEFAULT '{}', -- encrypted API keys
    settings JSONB DEFAULT '{}',
    is_active BOOLEAN DEFAULT true,
    last_sync_at TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_stores_tenant_id ON stores(tenant_id);
CREATE INDEX idx_stores_type ON stores(type);
```

### 3.4 Products Table

```sql
CREATE TABLE products (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id UUID NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    name VARCHAR(500) NOT NULL,
    sku VARCHAR(100),
    description TEXT,
    cost_price DECIMAL(15,2) DEFAULT 0,
    selling_price DECIMAL(15,2) DEFAULT 0,
    status VARCHAR(50) DEFAULT 'draft', -- draft, active, archived
    category VARCHAR(255),
    weight DECIMAL(8,2),
    dimensions JSONB DEFAULT '{}',
    images JSONB DEFAULT '[]',
    attributes JSONB DEFAULT '{}',
    tags TEXT[] DEFAULT '{}',
    created_by UUID REFERENCES users(id),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP
);

CREATE INDEX idx_products_tenant_id ON products(tenant_id);
CREATE INDEX idx_products_sku ON products(sku);
CREATE INDEX idx_products_status ON products(status);
CREATE INDEX idx_products_created_at ON products(created_at DESC);
```

### 3.5 Product Variants Table

```sql
CREATE TABLE product_variants (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    product_id UUID NOT NULL REFERENCES products(id) ON DELETE CASCADE,
    name VARCHAR(255) NOT NULL,
    sku VARCHAR(100),
    barcode VARCHAR(100),
    cost_price DECIMAL(15,2) DEFAULT 0,
    selling_price DECIMAL(15,2) DEFAULT 0,
    weight DECIMAL(8,2),
    options JSONB DEFAULT '{}', -- {"color": "red", "size": "M"}
    is_active BOOLEAN DEFAULT true,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP
);

CREATE INDEX idx_variants_product_id ON product_variants(product_id);
CREATE INDEX idx_variants_sku ON product_variants(sku);
```

### 3.6 Inventory Table

```sql
CREATE TABLE inventory (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id UUID NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    variant_id UUID NOT NULL REFERENCES product_variants(id) ON DELETE CASCADE,
    warehouse_id UUID NOT NULL REFERENCES warehouses(id) ON DELETE CASCADE,
    quantity INTEGER DEFAULT 0,
    reserved_quantity INTEGER DEFAULT 0,
    reorder_level INTEGER DEFAULT 10,
    low_stock_threshold INTEGER DEFAULT 5,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    UNIQUE(tenant_id, variant_id, warehouse_id)
);

CREATE INDEX idx_inventory_tenant ON inventory(tenant_id);
CREATE INDEX idx_inventory_variant ON inventory(variant_id);
CREATE INDEX idx_inventory_warehouse ON inventory(warehouse_id);
CREATE INDEX idx_inventory_low_stock ON inventory(quantity) WHERE quantity <= low_stock_threshold;
```

### 3.7 Inventory Movements Table

```sql
CREATE TABLE inventory_movements (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id UUID NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    variant_id UUID NOT NULL REFERENCES product_variants(id),
    warehouse_id UUID NOT NULL REFERENCES warehouses(id),
    type VARCHAR(50) NOT NULL, -- adjustment, order, return, transfer
    quantity_before INTEGER NOT NULL,
    quantity_change INTEGER NOT NULL,
    quantity_after INTEGER NOT NULL,
    reference_id UUID,
    reference_type VARCHAR(100), -- order_id, transfer_id
    reason VARCHAR(255),
    notes TEXT,
    created_by UUID REFERENCES users(id),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_movements_tenant ON inventory_movements(tenant_id);
CREATE INDEX idx_movements_variant ON inventory_movements(variant_id);
CREATE INDEX idx_movements_created ON inventory_movements(created_at DESC);
```

### 3.8 Orders Table

```sql
CREATE TABLE orders (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id UUID NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    order_number VARCHAR(50) UNIQUE NOT NULL,
    store_id UUID REFERENCES stores(id),
    store_order_id VARCHAR(100),
    status VARCHAR(50) DEFAULT 'pending', -- pending, confirmed, processing, shipped, delivered, cancelled
    source VARCHAR(50) DEFAULT 'manual', -- manual, tiktok, shopee
    
    -- Pricing
    subtotal DECIMAL(15,2) DEFAULT 0,
    discount_amount DECIMAL(15,2) DEFAULT 0,
    shipping_amount DECIMAL(15,2) DEFAULT 0,
    tax_amount DECIMAL(15,2) DEFAULT 0,
    total_amount DECIMAL(15,2) DEFAULT 0,
    
    -- Customer
    customer_name VARCHAR(255),
    customer_email VARCHAR(255),
    customer_phone VARCHAR(50),
    shipping_address JSONB,
    billing_address JSONB,
    
    -- Notes
    customer_notes TEXT,
    internal_notes TEXT,
    
    -- Timestamps
    order_date TIMESTAMP,
    paid_at TIMESTAMP,
    shipped_at TIMESTAMP,
    delivered_at TIMESTAMP,
    
    created_by UUID REFERENCES users(id),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP
);

CREATE INDEX idx_orders_tenant ON orders(tenant_id);
CREATE INDEX idx_orders_number ON orders(order_number);
CREATE INDEX idx_orders_store ON orders(store_id);
CREATE INDEX idx_orders_status ON orders(status);
CREATE INDEX idx_orders_created ON orders(created_at DESC);
CREATE INDEX idx_orders_store_order ON orders(store_id, store_order_id);
```

### 3.9 Order Items Table

```sql
CREATE TABLE order_items (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    order_id UUID NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
    variant_id UUID REFERENCES product_variants(id),
    
    -- Product Info (snapshot)
    product_id UUID,
    product_name VARCHAR(500) NOT NULL,
    variant_name VARCHAR(255),
    sku VARCHAR(100),
    
    -- Pricing
    unit_price DECIMAL(15,2) NOT NULL,
    quantity INTEGER NOT NULL DEFAULT 1,
    discount_amount DECIMAL(15,2) DEFAULT 0,
    total_amount DECIMAL(15,2) NOT NULL,
    
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_order_items_order ON order_items(order_id);
CREATE INDEX idx_order_items_variant ON order_items(variant_id);
```

### 3.10 Warehouses Table

```sql
CREATE TABLE warehouses (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id UUID NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    name VARCHAR(255) NOT NULL,
    code VARCHAR(50),
    address TEXT,
    city VARCHAR(100),
    country VARCHAR(100) DEFAULT 'Vietnam',
    phone VARCHAR(50),
    is_default BOOLEAN DEFAULT false,
    is_active BOOLEAN DEFAULT true,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_warehouses_tenant ON warehouses(tenant_id);
```

### 3.11 Integration Logs Table

```sql
CREATE TABLE integration_logs (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id UUID REFERENCES tenants(id) ON DELETE CASCADE,
    store_id UUID REFERENCES stores(id),
    event_type VARCHAR(100) NOT NULL, -- order.created, product.updated
    direction VARCHAR(20) NOT NULL, -- inbound, outbound
    endpoint VARCHAR(500),
    method VARCHAR(10),
    request_headers JSONB,
    request_payload JSONB,
    response_status INTEGER,
    response_body JSONB,
    error_message TEXT,
    duration_ms INTEGER,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_logs_tenant ON integration_logs(tenant_id);
CREATE INDEX idx_logs_store ON integration_logs(store_id);
CREATE INDEX idx_logs_event ON integration_logs(event_type);
CREATE INDEX idx_logs_created ON integration_logs(created_at DESC);
```

---

## 4. Database Functions

### 4.1 Generate Order Number

```sql
CREATE OR REPLACE FUNCTION generate_order_number(tenant_id_param UUID)
RETURNS VARCHAR AS $$
DECLARE
    year_prefix VARCHAR;
    sequence_num INTEGER;
BEGIN
    year_prefix := TO_CHAR(CURRENT_DATE, 'YY');
    
    SELECT COALESCE(MAX(
        CAST(SUBSTRING(order_number FROM 4) AS INTEGER)
    ), 0) + 1
    INTO sequence_num
    FROM orders
    WHERE tenant_id = tenant_id_param
    AND order_number LIKE year_prefix || '%';
    
    RETURN year_prefix || LPAD(sequence_num::TEXT, 6, '0');
END;
$$ LANGUAGE plpgsql;
```

### 4.2 Update Inventory After Order

```sql
CREATE OR REPLACE FUNCTION update_inventory_after_order()
RETURNS TRIGGER AS $$
BEGIN
    IF TG_OP = 'INSERT' THEN
        UPDATE inventory
        SET quantity = quantity - NEW.quantity,
            reserved_quantity = reserved_quantity + NEW.quantity,
            updated_at = CURRENT_TIMESTAMP
        WHERE variant_id = NEW.variant_id
        AND warehouse_id = (
            SELECT warehouse_id FROM orders WHERE id = NEW.order_id
        );
    END IF;
    
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
```

---

## 5. Migrations Naming Convention

```
Format: YYYY_MM_DD_HHMMSS_descriptive_name.php

Examples:
- 2026_05_01_000001_create_tenants_table.php
- 2026_05_01_000002_create_users_table.php
- 2026_05_01_000003_create_stores_table.php
- 2026_05_01_000004_create_warehouses_table.php
- 2026_05_01_000005_create_products_table.php
```

---

## 6. Indexing Strategy

### 6.1 Composite Indexes

```sql
-- Products: Common filter combinations
CREATE INDEX idx_products_tenant_status ON products(tenant_id, status);
CREATE INDEX idx_products_tenant_category ON products(tenant_id, category);
CREATE INDEX idx_products_tenant_status_created ON products(tenant_id, status, created_at DESC)
    WHERE deleted_at IS NULL;
CREATE INDEX idx_products_sku_tenant ON products(sku, tenant_id)
    WHERE deleted_at IS NULL;
CREATE INDEX idx_products_name_search ON products USING gin(to_tsvector('english', name));

-- Orders: Common filter combinations
CREATE INDEX idx_orders_tenant_status ON orders(tenant_id, status);
CREATE INDEX idx_orders_tenant_created ON orders(tenant_id, created_at DESC);
CREATE INDEX idx_orders_tenant_store_status ON orders(tenant_id, store_id, status);
CREATE INDEX idx_orders_customer_phone ON orders(customer_phone);
CREATE INDEX idx_orders_daily_stats ON orders(tenant_id, DATE(created_at), status)
    WHERE deleted_at IS NULL;
CREATE INDEX idx_orders_store_order ON orders(store_id, store_order_id)
    WHERE store_order_id IS NOT NULL;

-- Inventory: Stock queries
CREATE INDEX idx_inventory_tenant_variant_warehouse ON inventory(tenant_id, variant_id, warehouse_id);
CREATE INDEX idx_inventory_low_stock ON inventory(tenant_id, quantity, low_stock_threshold)
    WHERE quantity <= low_stock_threshold;

-- Product mappings: Lookup
CREATE INDEX idx_mappings_tenant_variant ON product_platform_mappings(tenant_id, product_variant_id);
CREATE INDEX idx_mappings_platform_sku ON product_platform_mappings(platform, platform_sku);
CREATE INDEX idx_mappings_store_platform ON product_platform_mappings(store_id, platform);

-- Integration logs: Query optimization (partitioned by date)
CREATE INDEX idx_logs_tenant_created ON integration_logs(tenant_id, created_at DESC);
CREATE INDEX idx_logs_store_event ON integration_logs(store_id, event_type);
```

### 6.2 Partial Indexes

```sql
-- Active products only
CREATE INDEX idx_products_active ON products(tenant_id, created_at DESC)
WHERE status = 'active' AND deleted_at IS NULL;

-- Pending orders (frequently queried)
CREATE INDEX idx_orders_pending ON orders(tenant_id, created_at DESC)
WHERE status = 'pending';

-- Low stock items
CREATE INDEX idx_inventory_low_stock ON inventory(quantity)
WHERE quantity <= low_stock_threshold;

-- Unread notifications
CREATE INDEX idx_notifications_unread ON notifications(user_id, created_at DESC)
WHERE is_read = false;

-- Failed webhook deliveries (for retry queries)
CREATE INDEX idx_webhook_deliveries_failed ON webhook_deliveries(webhook_id, next_retry_at)
WHERE status = 'failed';
```

### 6.3 Full-Text Search Indexes

```sql
-- Product search optimization
CREATE INDEX idx_products_search ON products USING gin(to_tsvector('vietnamese', name || ' ' || COALESCE(description, '')));

-- Order search (for admin queries)
CREATE INDEX idx_orders_search ON orders USING gin(to_tsvector('vietnamese', COALESCE(customer_name, '') || ' ' || COALESCE(order_number, '')));
```

### 6.4 Index Maintenance

```sql
-- Monitor index usage
SELECT
    schemaname,
    tablename,
    indexname,
    idx_scan,
    idx_tup_read,
    idx_tup_fetch
FROM pg_stat_user_indexes
WHERE schemaname = 'public'
ORDER BY idx_scan ASC;

-- Identify unused indexes
SELECT
    schemaname || '.' || tablename AS table,
    indexname,
    idx_scan
FROM pg_stat_user_indexes
WHERE idx_scan = 0
  AND indexname NOT LIKE '%_pkey'
  AND schemaname = 'public';

-- Reindex bloated indexes
REINDEX INDEX CONCURRENTLY idx_products_tenant_status;
```

---

## 7. Partitioning Strategy

### 7.1 Integration Logs Partitioning

```sql
-- Partition integration_logs by month
CREATE TABLE integration_logs (
    id UUID DEFAULT gen_random_uuid(),
    tenant_id UUID,
    store_id UUID,
    event_type VARCHAR(100) NOT NULL,
    direction VARCHAR(20) NOT NULL,
    endpoint VARCHAR(500),
    method VARCHAR(10),
    request_headers JSONB,
    request_payload JSONB,
    response_status INTEGER,
    response_body JSONB,
    error_message TEXT,
    duration_ms INTEGER,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) PARTITION BY RANGE (created_at);

-- Create monthly partitions
CREATE TABLE integration_logs_2026_05 PARTITION OF integration_logs
    FOR VALUES FROM ('2026-05-01') TO ('2026-06-01');

CREATE TABLE integration_logs_2026_06 PARTITION OF integration_logs
    FOR VALUES FROM ('2026-06-01') TO ('2026-07-01');

-- Create partitions automatically via function
CREATE OR REPLACE FUNCTION create_log_partition()
RETURNS void AS $$
DECLARE
    partition_date DATE;
    partition_name TEXT;
    start_date DATE;
    end_date DATE;
BEGIN
    partition_date := CURRENT_DATE + INTERVAL '1 month';
    partition_name := 'integration_logs_' || TO_CHAR(partition_date, 'YYYY_MM');
    start_date := DATE_TRUNC('month', partition_date);
    end_date := DATE_TRUNC('month', partition_date) + INTERVAL '1 month';
    
    EXECUTE format(
        'CREATE TABLE IF NOT EXISTS %I PARTITION OF integration_logs FOR VALUES FROM (%L) TO (%L)',
        partition_name,
        start_date,
        end_date
    );
END;
$$ LANGUAGE plpgsql;
```

### 7.2 Order Partitioning (Future)

```sql
-- For very high volume, consider partitioning orders by month
CREATE TABLE orders_partitioned (
    id UUID DEFAULT gen_random_uuid(),
    tenant_id UUID NOT NULL,
    order_number VARCHAR(50) UNIQUE NOT NULL,
    -- ... other columns ...
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) PARTITION BY RANGE (created_at);

-- Monthly partitions
CREATE TABLE orders_2026_05 PARTITION OF orders_partitioned
    FOR VALUES FROM ('2026-05-01') TO ('2026-06-01');
```

---

## 8. Database Functions (Enhanced)

### 8.1 Inventory Update Trigger

```sql
CREATE OR REPLACE FUNCTION update_inventory_after_order()
RETURNS TRIGGER AS $$
BEGIN
    IF TG_OP = 'INSERT' THEN
        -- Decrease quantity, increase reserved
        UPDATE inventory
        SET quantity = quantity - NEW.quantity,
            reserved_quantity = reserved_quantity + NEW.quantity,
            updated_at = CURRENT_TIMESTAMP
        WHERE variant_id = NEW.variant_id
          AND warehouse_id = (
              SELECT warehouse_id FROM orders WHERE id = NEW.order_id
          );
        RETURN NEW;
    ELSIF TG_OP = 'DELETE' THEN
        -- Restore on cancellation
        IF EXISTS (SELECT 1 FROM orders WHERE id = OLD.order_id AND status = 'cancelled') THEN
            UPDATE inventory
            SET quantity = quantity + OLD.quantity,
                reserved_quantity = reserved_quantity - OLD.quantity,
                updated_at = CURRENT_TIMESTAMP
            WHERE variant_id = OLD.variant_id
              AND warehouse_id = (
                  SELECT warehouse_id FROM orders WHERE id = OLD.order_id
              );
        END IF;
        RETURN OLD;
    END IF;
    
    RETURN NULL;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trigger_update_inventory_order_item
AFTER INSERT OR DELETE ON order_items
FOR EACH ROW
EXECUTE FUNCTION update_inventory_after_order();
```

### 8.2 Order Number Generation (Enhanced)

```sql
CREATE OR REPLACE FUNCTION generate_order_number(p_tenant_id UUID)
RETURNS VARCHAR AS $$
DECLARE
    year_prefix VARCHAR;
    month_prefix VARCHAR;
    sequence_num INTEGER;
    new_number VARCHAR;
BEGIN
    year_prefix := TO_CHAR(CURRENT_DATE, 'yy');      -- e.g., "26"
    month_prefix := TO_CHAR(CURRENT_DATE, 'mm');     -- e.g., "05"
    
    -- Get max sequence for current month
    SELECT COALESCE(MAX(
        CAST(SUBSTRING(order_number FROM 4) AS INTEGER)
    ), 0) + 1
    INTO sequence_num
    FROM orders
    WHERE tenant_id = p_tenant_id
      AND order_number LIKE year_prefix || month_prefix || '%'
      AND LENGTH(order_number) = 10;
    
    -- Format: YYMMSSSSSS (2+2+6 = 10 digits)
    new_number := year_prefix
               || month_prefix
               || LPAD(sequence_num::TEXT, 6, '0');
    
    RETURN new_number;
END;
$$ LANGUAGE plpgsql;
```

### 8.3 Soft Delete Helper

```sql
CREATE OR REPLACE FUNCTION soft_delete_cascade()
RETURNS TRIGGER AS $$
BEGIN
    -- When a product is soft-deleted, also soft-delete its variants
    IF TG_OP = 'UPDATE' AND NEW.deleted_at IS NOT NULL AND OLD.deleted_at IS NULL THEN
        UPDATE product_variants
        SET deleted_at = NEW.deleted_at
        WHERE product_id = NEW.id AND deleted_at IS NULL;
        
        -- Also update related inventory (optional - may want to keep for reporting)
        -- UPDATE inventory SET updated_at = NOW() WHERE variant_id IN (SELECT id FROM product_variants WHERE product_id = NEW.id);
    END IF;
    
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trigger_product_soft_delete
AFTER UPDATE ON products
FOR EACH ROW
EXECUTE FUNCTION soft_delete_cascade();
```

---

## 9. Data Retention Policy

### 9.1 Retention Periods

| Table | Retention | Archive Strategy |
|-------|-----------|------------------|
| integration_logs | 90 days | Archive to S3 before delete |
| notification_logs | 30 days | Delete after archive |
| audit_logs | 2 years | Archive to S3 |
| order_items | 7 years | Legal requirement |
| orders | 7 years | Legal requirement |
| inventory_movements | 3 years | Archive to S3 |

### 9.2 Archival Process

```sql
-- Archive old logs to S3
CREATE OR REPLACE FUNCTION archive_old_logs()
RETURNS void AS $$
DECLARE
    cutoff_date DATE := CURRENT_DATE - INTERVAL '90 days';
BEGIN
    -- Export to S3 (using postgres_fdw or COPY)
    COPY (
        SELECT * FROM integration_logs
        WHERE created_at < cutoff_date
    ) TO 's3://bucket/archives/integration_logs_' || TO_CHAR(cutoff_date, 'YYYY-MM-DD') || '.csv';
    
    -- Delete archived records
    DELETE FROM integration_logs WHERE created_at < cutoff_date;
    
    RAISE NOTICE 'Archived and deleted logs older than %', cutoff_date;
END;
$$ LANGUAGE plpgsql;
```

---

## 10. Migration Best Practices

### 10.1 Safe Migration Pattern

```php
// Safe migration: Add nullable column first, deploy, then add constraints
class SafeMigrationExample extends Migration
{
    public function up(): void
    {
        // Phase 1: Add nullable column
        Schema::table('orders', function (Blueprint $table) {
            $table->string('shipping_provider')->nullable()->after('shipping_amount');
        });
    }
}

// After deployment and data backfill:
class AddConstraintMigration extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('shipping_provider')->nullable(false)->change();
        });
    }
}
```

### 10.2 Large Table Migrations

```php
// For large tables, use chunked processing
class LargeTableMigration extends Migration
{
    public function up(): void
    {
        // Add new column as nullable
        Schema::table('orders', function (Blueprint $table) {
            $table->uuid('batch_id')->nullable()->after('id');
        });

        // Create index concurrently (non-blocking)
        DB::statement('CREATE INDEX CONCURRENTLY idx_orders_batch_id ON orders(batch_id)');

        // Backfill in chunks
        Order::whereNull('batch_id')
            ->whereNotNull('created_at')
            ->chunkById(1000, function ($orders) {
                foreach ($orders as $order) {
                    $order->update(['batch_id' => Uuid::generate()]);
                }
            });
    }
}
```

---

**Document Version:** 1.1.0
**Last Updated:** 2026-05-08
