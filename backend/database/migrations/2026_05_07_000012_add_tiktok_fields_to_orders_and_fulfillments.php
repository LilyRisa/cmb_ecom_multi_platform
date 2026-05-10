<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Add fulfillment columns only if they don't exist
        if (!Schema::hasColumn('fulfillments', 'carrier_id')) {
            Schema::table('fulfillments', function (Blueprint $table) {
                $table->string('carrier_id')->nullable()->after('carrier');
            });
        }
        
        if (!Schema::hasColumn('fulfillments', 'status')) {
            Schema::table('fulfillments', function (Blueprint $table) {
                $table->string('status')->default('pending')->after('carrier_id');
            });
        }
        
        if (!Schema::hasColumn('fulfillments', 'tiktok_package_data')) {
            Schema::table('fulfillments', function (Blueprint $table) {
                $table->json('tiktok_package_data')->nullable()->after('delivered_at');
            });
        }

        // Add order columns only if they don't exist
        if (!Schema::hasColumn('orders', 'external_order_id')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('external_order_id')->nullable()->after('store_order_id');
            });
        }
        
        if (!Schema::hasColumn('orders', 'external_platform')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('external_platform')->nullable()->after('external_order_id');
            });
        }
        
        if (!Schema::hasColumn('orders', 'seller_note')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('seller_note')->nullable()->after('internal_notes');
            });
        }
        
        if (!Schema::hasColumn('orders', 'currency')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('currency', 3)->default('VND')->after('total_amount');
            });
        }
        
        if (!Schema::hasColumn('orders', 'tiktok_data')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->json('tiktok_data')->nullable()->after('seller_note');
            });
        }
    }

    public function down(): void
    {
        // Only drop columns if they exist
        if (Schema::hasColumn('fulfillments', 'carrier_id')) {
            Schema::table('fulfillments', function (Blueprint $table) {
                $table->dropColumn(['carrier_id']);
            });
        }
        
        if (Schema::hasColumn('fulfillments', 'status')) {
            Schema::table('fulfillments', function (Blueprint $table) {
                $table->dropColumn(['status']);
            });
        }
        
        if (Schema::hasColumn('fulfillments', 'tiktok_package_data')) {
            Schema::table('fulfillments', function (Blueprint $table) {
                $table->dropColumn(['tiktok_package_data']);
            });
        }

        if (Schema::hasColumn('orders', 'external_order_id')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn(['external_order_id']);
            });
        }
        
        if (Schema::hasColumn('orders', 'external_platform')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn(['external_platform']);
            });
        }
        
        if (Schema::hasColumn('orders', 'seller_note')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn(['seller_note']);
            });
        }
        
        if (Schema::hasColumn('orders', 'currency')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn(['currency']);
            });
        }
        
        if (Schema::hasColumn('orders', 'tiktok_data')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn(['tiktok_data']);
            });
        }
    }
};
