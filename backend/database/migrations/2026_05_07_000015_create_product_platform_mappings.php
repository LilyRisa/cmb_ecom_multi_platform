<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Tạo bảng product_platform_mappings để ghép nối SKU sản phẩm trên hệ thống
     * với SKU trên các sàn thương mại (TikTok, Shopee, Lazada,...)
     */
    public function up(): void
    {
        Schema::create('product_platform_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->onDelete('cascade');
            $table->foreignId('product_variant_id')->constrained('product_variants')->onDelete('cascade');

            // Thông tin về sản phẩm trên sàn
            $table->string('platform', 50)->comment('tiktok, shopee, lazada, amazon, etc');
            $table->string('platform_product_id', 255)->nullable()->comment('ID sản phẩm trên sàn');
            $table->string('platform_variant_id', 255)->nullable()->comment('ID biến thể trên sàn');
            $table->string('platform_sku', 255)->nullable()->comment('SKU trên sàn');
            $table->string('platform_product_name', 500)->nullable()->comment('Tên sản phẩm trên sàn');
            $table->string('platform_image_url', 1000)->nullable()->comment('URL ảnh trên sàn');
            $table->decimal('platform_price', 15, 2)->nullable()->comment('Giá trên sàn');
            $table->integer('platform_stock')->nullable()->comment('Tồn kho trên sàn');

            // Trạng thái mapping
            $table->enum('status', ['active', 'inactive', 'syncing', 'error'])->default('active');
            $table->text('error_message')->nullable()->comment('Lỗi nếu có');
            $table->timestamp('last_synced_at')->nullable()->comment('Thời gian đồng bộ cuối');

            // Ghép nối tự động
            $table->enum('match_type', ['exact_sku', 'similar_name', 'manual', 'barcode'])->nullable()
                ->comment('Loại ghép nối: exact_sku (SKU trùng khớp), similar_name (tên tương tự), manual (thủ công), barcode (mã vạch)');
            $table->decimal('match_confidence', 5, 2)->nullable()->comment('Độ chính xác ghép nối (0-100)');

            // Metadata bổ sung
            $table->json('platform_data')->nullable()->comment('Dữ liệu bổ sung từ platform');
            $table->json('settings')->nullable()->comment('Cài đặt riêng cho mapping này (vd: auto_update_price, auto_update_stock)');

            // Timestamps
            $table->timestamps();
            $table->softDeletes();

            // Indexes
            $table->index(['tenant_id', 'platform']);
            $table->index(['product_variant_id', 'platform']);
            $table->index(['platform_product_id', 'platform']);
            $table->unique(['tenant_id', 'platform', 'platform_variant_id'], 'unique_platform_mapping');
        });

        // Tạo bảng sync_logs để tracking lịch sử đồng bộ
        Schema::create('product_mapping_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->onDelete('cascade');
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->onDelete('set null');
            $table->foreignId('mapping_id')->nullable()->constrained('product_platform_mappings')->onDelete('set null');
            $table->string('platform', 50);
            $table->string('action', 50)->comment('create, update, delete, sync');
            $table->enum('status', ['pending', 'success', 'failed'])->default('pending');
            $table->text('request_data')->nullable();
            $table->text('response_data')->nullable();
            $table->text('error_message')->nullable();
            $table->integer('items_synced')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'platform', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_mapping_sync_logs');
        Schema::dropIfExists('product_platform_mappings');
    }
};
