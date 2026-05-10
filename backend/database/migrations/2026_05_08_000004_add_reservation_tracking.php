<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table) {
            // Add reserved_until column to track when reservation expires
            // This allows for per-order reservation timeout instead of global timeout
            if (!Schema::hasColumn('inventory_movements', 'reserved_until')) {
                $table->timestamp('reserved_until')->nullable()->after('notes');
            }

            // Add index for efficient cleanup queries
            if (!Schema::hasIndex('inventory_movements', 'idx_movements_reserved_until')) {
                $table->index('reserved_until', 'idx_movements_reserved_until');
            }
        });

        // Add index for orders status lookup (for expired reservation queries)
        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasIndex('orders', 'idx_orders_status_created')) {
                $table->index(['status', 'created_at'], 'idx_orders_status_created');
            }
        });
    }

    public function down(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->dropIndex('idx_movements_reserved_until');
            $table->dropColumn('reserved_until');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('idx_orders_status_created');
        });
    }
};
