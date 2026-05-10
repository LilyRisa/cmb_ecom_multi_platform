<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Thêm các trạng thái mới cho đơn hàng theo workflow:
     * - awaiting_print: Chờ in (sau khi bấm chuẩn bị hàng)
     * - ready_to_ship: Sẵn sàng giao (đã in xong, chờ giao)
     * - picking_up: Đang chờ lấy hàng
     * - in_transit: Đang vận chuyển
     * - delivered: Đã giao hàng thành công
     * - failed_delivery: Giao hàng thất bại
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Thêm cột workflow_status để theo dõi trạng thái workflow chi tiết
            if (!Schema::hasColumn('orders', 'workflow_status')) {
                $table->string('workflow_status', 50)->nullable()->after('status');
            }

            // Thêm cột để tracking thao tác giao hàng (sẽ dùng cho quét đơn nội bộ)
            if (!Schema::hasColumn('orders', 'handed_over_at')) {
                $table->timestamp('handed_over_at')->nullable()->after('delivered_at');
            }
            if (!Schema::hasColumn('orders', 'handed_over_by')) {
                $table->unsignedBigInteger('handed_over_by')->nullable()->after('handed_over_at');
            }

            // Thêm cột print_status để tracking việc in đơn
            if (!Schema::hasColumn('orders', 'print_status')) {
                $table->enum('print_status', ['pending', 'printed', 'failed'])->default('pending')->after('workflow_status');
            }
            if (!Schema::hasColumn('orders', 'printed_at')) {
                $table->timestamp('printed_at')->nullable()->after('print_status');
            }
            if (!Schema::hasColumn('orders', 'printed_by')) {
                $table->unsignedBigInteger('printed_by')->nullable()->after('printed_at');
            }

            // Thêm cột để track ĐVVC xác nhận
            if (!Schema::hasColumn('orders', 'carrier_confirmed_at')) {
                $table->timestamp('carrier_confirmed_at')->nullable()->after('handed_over_at');
            }

            // Thêm cột delivery_attempt để tracking số lần giao thử
            if (!Schema::hasColumn('orders', 'delivery_attempts')) {
                $table->unsignedInteger('delivery_attempts')->default(0)->after('carrier_confirmed_at');
            }

            // Thêm cột estimated_delivery để lưu dự kiến ngày giao
            if (!Schema::hasColumn('orders', 'estimated_delivery')) {
                $table->date('estimated_delivery')->nullable()->after('delivery_attempts');
            }
        });

        // Tạo bảng order_print_logs để log việc in đơn
        if (!Schema::hasTable('order_print_logs')) {
            Schema::create('order_print_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_id')->constrained()->onDelete('cascade');
                $table->string('print_type', 50)->comment('waybill, invoice, label, etc');
                $table->enum('status', ['pending', 'success', 'failed'])->default('pending');
                $table->text('error_message')->nullable();
                $table->string('printer_name', 100)->nullable();
                $table->json('metadata')->nullable();
                $table->foreignId('printed_by')->nullable()->constrained('users')->onDelete('set null');
                $table->timestamps();

                $table->index(['order_id', 'print_type']);
                $table->index('printed_by');
            });
        }

        // Tạo bảng order_delivery_logs để log các sự kiện giao hàng
        if (!Schema::hasTable('order_delivery_logs')) {
            Schema::create('order_delivery_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_id')->constrained()->onDelete('cascade');
                $table->string('event_type', 50)->comment('picked_up, in_transit, delivered, failed, returned');
                $table->string('event_description')->nullable();
                $table->string('location', 255)->nullable()->comment('Địa điểm xảy ra sự kiện');
                $table->timestamp('event_time')->nullable()->comment('Thời gian sự kiện xảy ra');
                $table->json('event_data')->nullable()->comment('Dữ liệu bổ sung từ API ĐVVC');
                $table->string('source', 50)->default('internal')->comment('internal, carrier_api, webhook');
                $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
                $table->timestamps();

                $table->index(['order_id', 'event_type']);
                $table->index('event_time');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'workflow_status')) {
                $table->dropColumn('workflow_status');
            }
            if (Schema::hasColumn('orders', 'handed_over_at')) {
                $table->dropColumn('handed_over_at');
            }
            if (Schema::hasColumn('orders', 'handed_over_by')) {
                $table->dropColumn('handed_over_by');
            }
            if (Schema::hasColumn('orders', 'print_status')) {
                $table->dropColumn('print_status');
            }
            if (Schema::hasColumn('orders', 'printed_at')) {
                $table->dropColumn('printed_at');
            }
            if (Schema::hasColumn('orders', 'printed_by')) {
                $table->dropColumn('printed_by');
            }
            if (Schema::hasColumn('orders', 'carrier_confirmed_at')) {
                $table->dropColumn('carrier_confirmed_at');
            }
            if (Schema::hasColumn('orders', 'delivery_attempts')) {
                $table->dropColumn('delivery_attempts');
            }
            if (Schema::hasColumn('orders', 'estimated_delivery')) {
                $table->dropColumn('estimated_delivery');
            }
        });

        Schema::dropIfExists('order_print_logs');
        Schema::dropIfExists('order_delivery_logs');
    }
};
