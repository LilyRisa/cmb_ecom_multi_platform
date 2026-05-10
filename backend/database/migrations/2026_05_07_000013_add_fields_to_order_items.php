<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->string('external_item_id')->nullable()->after('variant_id');
            $table->string('image_url')->nullable()->after('total_amount');
            $table->json('tiktok_sku_info')->nullable()->after('image_url');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['external_item_id', 'image_url', 'tiktok_sku_info']);
        });
    }
};
