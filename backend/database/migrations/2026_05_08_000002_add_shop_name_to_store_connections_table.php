<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Only add columns if they don't exist (for fresh installs or partial migrations)
        if (!Schema::hasColumn('store_connections', 'shop_name')) {
            Schema::table('store_connections', function (Blueprint $table) {
                $table->string('shop_name')->nullable()->after('platform');
            });
        }
        
        if (!Schema::hasColumn('store_connections', 'connected_at')) {
            Schema::table('store_connections', function (Blueprint $table) {
                $table->timestamp('connected_at')->nullable()->after('expires_at');
            });
        }
    }

    public function down(): void
    {
        // Only drop columns if they exist
        if (Schema::hasColumn('store_connections', 'shop_name')) {
            Schema::table('store_connections', function (Blueprint $table) {
                $table->dropColumn('shop_name');
            });
        }
        
        if (Schema::hasColumn('store_connections', 'connected_at')) {
            Schema::table('store_connections', function (Blueprint $table) {
                $table->dropColumn('connected_at');
            });
        }
    }
};
