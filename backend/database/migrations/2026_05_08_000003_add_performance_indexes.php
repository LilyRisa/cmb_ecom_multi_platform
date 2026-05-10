<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Product indexes
        Schema::table('products', function (Blueprint $table) {
            // Composite index for tenant + status filtering
            if (!Schema::hasIndex('products', 'idx_products_tenant_status')) {
                $table->index(['tenant_id', 'status'], 'idx_products_tenant_status');
            }
            // Composite index for tenant + category filtering
            if (!Schema::hasIndex('products', 'idx_products_tenant_category')) {
                $table->index(['tenant_id', 'category'], 'idx_products_tenant_category');
            }
            // Index for SKU lookup
            if (!Schema::hasIndex('products', 'idx_products_sku')) {
                $table->index('sku', 'idx_products_sku');
            }
        });

        // Order indexes
        Schema::table('orders', function (Blueprint $table) {
            // Composite index for tenant + status filtering
            if (!Schema::hasIndex('orders', 'idx_orders_tenant_status')) {
                $table->index(['tenant_id', 'status'], 'idx_orders_tenant_status');
            }
            // Composite index for tenant + created_at (for date filtering)
            if (!Schema::hasIndex('orders', 'idx_orders_tenant_created')) {
                $table->index(['tenant_id', 'created_at'], 'idx_orders_tenant_created');
            }
            // Composite index for tenant + store + status
            if (!Schema::hasIndex('orders', 'idx_orders_tenant_store_status')) {
                $table->index(['tenant_id', 'store_id', 'status'], 'idx_orders_tenant_store_status');
            }
            // Index for customer phone lookup
            if (!Schema::hasIndex('orders', 'idx_orders_customer_phone')) {
                $table->index('customer_phone', 'idx_orders_customer_phone');
            }
            // Composite index for idempotency (prevent duplicate orders from webhooks)
            if (!Schema::hasIndex('orders', 'idx_orders_external_order')) {
                $table->index(['tenant_id', 'store_id', 'external_order_id'], 'idx_orders_external_order')
                    ->where('external_order_id', 'IS NOT', null);
            }
            // Index for order number (unique per tenant)
            if (!Schema::hasIndex('orders', 'idx_orders_order_number')) {
                $table->index(['tenant_id', 'order_number'], 'idx_orders_order_number');
            }
        });

        // Inventory indexes
        Schema::table('inventory', function (Blueprint $table) {
            // Composite index for tenant + variant lookup
            if (!Schema::hasIndex('inventory', 'idx_inventory_tenant_variant')) {
                $table->index(['tenant_id', 'variant_id'], 'idx_inventory_tenant_variant');
            }
            // Composite index for tenant + warehouse
            if (!Schema::hasIndex('inventory', 'idx_inventory_tenant_warehouse')) {
                $table->index(['tenant_id', 'warehouse_id'], 'idx_inventory_tenant_warehouse');
            }
        });

        // Inventory movements indexes
        Schema::table('inventory_movements', function (Blueprint $table) {
            // Composite index for variant + date range
            if (!Schema::hasIndex('inventory_movements', 'idx_movements_variant_created')) {
                $table->index(['variant_id', 'created_at'], 'idx_movements_variant_created');
            }
            // Composite index for reference lookups
            if (!Schema::hasIndex('inventory_movements', 'idx_movements_reference')) {
                $table->index(['reference_type', 'reference_id'], 'idx_movements_reference');
            }
        });

        // Product platform mappings indexes
        Schema::table('product_platform_mappings', function (Blueprint $table) {
            // Composite index for variant mapping lookup
            if (!Schema::hasIndex('product_platform_mappings', 'idx_mappings_tenant_variant')) {
                $table->index(['tenant_id', 'product_variant_id'], 'idx_mappings_tenant_variant');
            }
            // Composite index for platform variant lookup
            if (!Schema::hasIndex('product_platform_mappings', 'idx_mappings_platform')) {
                $table->index(['platform', 'platform_variant_id'], 'idx_mappings_platform');
            }
            // Unique constraint for idempotent mapping
            if (!Schema::hasIndex('product_platform_mappings', 'idx_mappings_unique')) {
                $table->unique(
                    ['tenant_id', 'platform', 'platform_variant_id'],
                    'idx_mappings_unique'
                );
            }
        });

        // Store connections indexes
        Schema::table('store_connections', function (Blueprint $table) {
            // Index for platform + status filtering
            if (!Schema::hasIndex('store_connections', 'idx_connections_platform_status')) {
                $table->index(['platform', 'status'], 'idx_connections_platform_status');
            }
            // Index for token expiry checking
            if (!Schema::hasIndex('store_connections', 'idx_connections_token_expiry')) {
                $table->index('expires_at', 'idx_connections_token_expiry');
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('idx_products_tenant_status');
            $table->dropIndex('idx_products_tenant_category');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('idx_orders_tenant_status');
            $table->dropIndex('idx_orders_tenant_created');
            $table->dropIndex('idx_orders_tenant_store_status');
            $table->dropIndex('idx_orders_customer_phone');
            $table->dropIndex('idx_orders_external_order');
            $table->dropIndex('idx_orders_order_number');
        });

        Schema::table('inventory', function (Blueprint $table) {
            $table->dropIndex('idx_inventory_tenant_variant');
            $table->dropIndex('idx_inventory_tenant_warehouse');
        });

        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->dropIndex('idx_movements_variant_created');
            $table->dropIndex('idx_movements_reference');
        });

        Schema::table('product_platform_mappings', function (Blueprint $table) {
            $table->dropIndex('idx_mappings_tenant_variant');
            $table->dropIndex('idx_mappings_platform');
            $table->dropUnique('idx_mappings_unique');
        });

        Schema::table('store_connections', function (Blueprint $table) {
            $table->dropIndex('idx_connections_platform_status');
            $table->dropIndex('idx_connections_token_expiry');
        });
    }
};
