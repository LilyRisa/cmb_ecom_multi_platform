<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 50)->unique();
            $table->enum('platform', ['tiktok', 'shopee', 'lazada', 'manual'])->default('manual');
            $table->string('api_key')->nullable();
            $table->string('api_secret')->nullable();
            $table->string('shop_id')->nullable()->index();
            $table->string('status', 20)->default('active');
            $table->json('settings')->nullable();
            $table->json('webhook_config')->nullable();
            $table->timestamp('last_sync_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'code']);
            $table->index(['platform', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stores');
    }
};
