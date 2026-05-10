<?php

namespace App\Jobs\Inventory;

use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessExpiredReservations implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 60;

    protected ?int $tenantId;
    protected int $timeoutMinutes;

    /**
     * Create a new job instance.
     */
    public function __construct(?int $tenantId, int $timeoutMinutes = 30)
    {
        $this->tenantId = $tenantId;
        $this->timeoutMinutes = $timeoutMinutes;
        $this->onQueue('inventory');
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $cutoffTime = now()->subMinutes($this->timeoutMinutes);

        $query = InventoryMovement::query()
            ->where('type', InventoryMovement::TYPE_ORDER)
            ->where('created_at', '<', $cutoffTime)
            ->whereNotNull('reference_type')
            ->whereNotNull('reference_id');

        if ($this->tenantId) {
            $query->where('tenant_id', $this->tenantId);
        }

        // Get unique variant-warehouse combinations with expired reservations
        $expiredReservations = $query
            ->select('tenant_id', 'variant_id', 'warehouse_id', DB::raw('SUM(quantity_change) as total_reserved'))
            ->groupBy('tenant_id', 'variant_id', 'warehouse_id')
            ->having('total_reserved', '>', 0)
            ->get();

        $processedCount = 0;
        $releasedStock = 0;

        foreach ($expiredReservations as $reservation) {
            try {
                $result = $this->processExpiredReservation($reservation);

                if ($result['released'] > 0) {
                    $processedCount++;
                    $releasedStock += $result['released'];

                    Log::info('Released expired stock reservation', [
                        'tenant_id' => $reservation->tenant_id,
                        'variant_id' => $reservation->variant_id,
                        'warehouse_id' => $reservation->warehouse_id,
                        'released_quantity' => $result['released'],
                        'orders_affected' => $result['orders_count'],
                    ]);
                }
            } catch (\Exception $e) {
                Log::error('Failed to process expired reservation', [
                    'tenant_id' => $reservation->tenant_id,
                    'variant_id' => $reservation->variant_id,
                    'warehouse_id' => $reservation->warehouse_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        Log::info('ProcessExpiredReservations completed', [
            'tenant_id' => $this->tenantId ?? 'all',
            'timeout_minutes' => $this->timeoutMinutes,
            'variants_processed' => $processedCount,
            'total_stock_released' => $releasedStock,
        ]);
    }

    /**
     * Process expired reservations for a specific variant-warehouse combination
     */
    protected function processExpiredReservation(object $reservation): array
    {
        return DB::transaction(function () use ($reservation) {
            // Lock the inventory row
            $inventory = Inventory::where('tenant_id', $reservation->tenant_id)
                ->where('variant_id', $reservation->variant_id)
                ->where('warehouse_id', $reservation->warehouse_id)
                ->lockForUpdate()
                ->first();

            if (!$inventory || $inventory->reserved_quantity <= 0) {
                return ['released' => 0, 'orders_count' => 0];
            }

            // Get orders that are still in PENDING status (not confirmed/processed)
            // These are the candidates for releasing reserved stock
            $expiredOrderIds = $this->getExpiredOrderIds(
                $reservation->tenant_id,
                $reservation->variant_id,
                $reservation->warehouse_id
            );

            if ($expiredOrderIds->isEmpty()) {
                return ['released' => 0, 'orders_count' => 0];
            }

            // Calculate how much to release (up to the reserved quantity)
            $toRelease = min($inventory->reserved_quantity, $reservation->total_reserved);

            // Get order details for logging
            $ordersCount = $expiredOrderIds->count();

            // Release the reserved quantity
            $inventory->decrement('reserved_quantity', $toRelease);

            // Log the release movement
            InventoryMovement::create([
                'tenant_id' => $reservation->tenant_id,
                'variant_id' => $reservation->variant_id,
                'warehouse_id' => $reservation->warehouse_id,
                'type' => InventoryMovement::TYPE_ORDER_CANCEL,
                'quantity_before' => $inventory->quantity,
                'quantity_change' => $toRelease,
                'quantity_after' => $inventory->quantity,
                'reason' => "Stock released due to reservation timeout ({$this->timeoutMinutes} minutes)",
                'reference_type' => 'expired_reservations_cleanup',
                'reference_id' => now()->timestamp,
            ]);

            return [
                'released' => $toRelease,
                'orders_count' => $ordersCount,
            ];
        });
    }

    /**
     * Get order IDs that have expired reservations
     */
    protected function getExpiredOrderIds(int $tenantId, int $variantId, int $warehouseId): \Illuminate\Support\Collection
    {
        $cutoffTime = now()->subMinutes($this->timeoutMinutes);

        // Get reservation movements that are old and belong to pending orders
        return DB::table('inventory_movements')
            ->join('orders', function ($join) {
                $join->on('inventory_movements.reference_id', '=', 'orders.id')
                    ->where('inventory_movements.reference_type', '=', 'order');
            })
            ->where('inventory_movements.tenant_id', $tenantId)
            ->where('inventory_movements.variant_id', $variantId)
            ->where('inventory_movements.warehouse_id', $warehouseId)
            ->where('inventory_movements.type', InventoryMovement::TYPE_ORDER)
            ->where('inventory_movements.created_at', '<', $cutoffTime)
            ->where('orders.status', 'pending') // Only release from pending orders
            ->distinct()
            ->pluck('orders.id');
    }

    /**
     * Handle job failure
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('ProcessExpiredReservations job failed', [
            'tenant_id' => $this->tenantId,
            'timeout_minutes' => $this->timeoutMinutes,
            'error' => $exception->getMessage(),
        ]);
    }
}
