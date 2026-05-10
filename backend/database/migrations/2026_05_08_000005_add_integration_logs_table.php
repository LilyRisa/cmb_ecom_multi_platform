<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Create integration_logs table with partitioning
        // Note: PostgreSQL partitioning is recommended for this table
        // For MySQL, partitioning by RANGE (created_at) is supported

        if (!Schema::hasTable('integration_logs')) {
            Schema::create('integration_logs', function (Blueprint $table) {
                $table->id();
                $table->uuid('tenant_id')->nullable()->index();
                $table->string('store_id')->nullable()->index();
                $table->string('platform', 50)->nullable()->index();
                $table->string('event_type', 100)->nullable();
                $table->string('event_name', 100)->nullable();
                $table->json('request_payload')->nullable();
                $table->json('response_payload')->nullable();
                $table->integer('status_code')->nullable();
                $table->string('status', 20)->nullable()->index(); // success, failed, pending
                $table->text('error_message')->nullable();
                $table->string('source', 50)->default('internal'); // internal, webhook, api
                $table->string('action', 100)->nullable();
                $table->json('metadata')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 500)->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->integer('duration_ms')->nullable();
                $table->timestamps();

                // Indexes for common queries
                $table->index(['tenant_id', 'created_at'], 'idx_logs_tenant_created');
                $table->index(['tenant_id', 'store_id', 'created_at'], 'idx_logs_tenant_store_created');
                $table->index(['tenant_id', 'platform', 'event_type'], 'idx_logs_tenant_platform_event');
                $table->index(['tenant_id', 'status', 'created_at'], 'idx_logs_tenant_status_created');
                $table->index(['event_type', 'created_at'], 'idx_logs_event_created');
            });
        }

        // Create integration_logs_aggregates table for quick statistics
        if (!Schema::hasTable('integration_logs_aggregates')) {
            Schema::create('integration_logs_aggregates', function (Blueprint $table) {
                $table->id();
                $table->uuid('tenant_id');
                $table->string('store_id')->nullable();
                $table->string('platform', 50)->nullable();
                $table->date('date'); // Daily aggregation
                $table->string('event_type', 100)->nullable();
                $table->string('status', 20)->nullable();
                $table->integer('total_count')->default(0);
                $table->integer('success_count')->default(0);
                $table->integer('failed_count')->default(0);
                $table->integer('total_duration_ms')->default(0);
                $table->integer('avg_duration_ms')->nullable();
                $table->timestamps();

                $table->unique(
                    ['tenant_id', 'store_id', 'platform', 'date', 'event_type', 'status'],
                    'idx_aggregates_unique'
                );
                $table->index(['tenant_id', 'date'], 'idx_aggregates_tenant_date');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_logs_aggregates');
        Schema::dropIfExists('integration_logs');
    }
};
