<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tiktok_shops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->nullable()->constrained()->nullOnDelete();
            
            // TikTok Shop identifiers
            $table->string('shop_id')->unique()->comment('TikTok Shop ID');
            $table->string('shop_name')->nullable();
            $table->string('seller_id')->nullable();
            $table->string('seller_name')->nullable();
            
            // OAuth tokens
            $table->text('access_token');
            $table->text('refresh_token')->nullable();
            
            // Token expiration
            $table->timestamp('access_token_expired_at')->nullable();
            $table->timestamp('refresh_token_expired_at')->nullable();
            
            // Status
            $table->string('status', 32)->default('active')->comment('active, inactive, expired, revoked');
            $table->string('shop_cipher')->nullable()->comment('Shop cipher for API calls');
            
            // Metadata
            $table->json('permissions')->nullable()->comment('List of API permissions granted');
            $table->json('metadata')->nullable();
            
            // Sync tracking
            $table->timestamp('last_sync_at')->nullable();
            $table->timestamp('last_order_sync_at')->nullable();
            $table->timestamp('last_product_sync_at')->nullable();
            
            // Webhook configuration
            $table->boolean('webhook_enabled')->default(false);
            $table->string('webhook_subscription_id')->nullable();
            
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['shop_id', 'status']);
            $table->index(['access_token_expired_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tiktok_shops');
    }
};
