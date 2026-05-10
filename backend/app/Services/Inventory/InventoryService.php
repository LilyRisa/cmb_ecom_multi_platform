<?php

namespace App\Services\Inventory;

use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use App\Services\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class InventoryService
{
    public function __construct(
        private TenantContext $tenantContext
    ) {}

    public function getStock(ProductVariant $variant, ?Warehouse $warehouse = null): Collection
    {
        $query = Inventory::byTenant()->forVariant($variant->id);

        if ($warehouse) {
            $query->forWarehouse($warehouse->id);
        }

        return $query->with(['warehouse'])->get();
    }

    public function getTotalStock(ProductVariant $variant): int
    {
        return Inventory::byTenant()
            ->forVariant($variant->id)
            ->sum('quantity');
    }

    public function getAvailableStock(ProductVariant $variant, ?Warehouse $warehouse = null): int
    {
        $query = Inventory::byTenant()
            ->forVariant($variant->id)
            ->selectRaw('SUM(quantity - reserved_quantity) as available');

        if ($warehouse) {
            $query->forWarehouse($warehouse->id);
        }

        return (int) $query->value('available') ?? 0;
    }

    public function hasStock(ProductVariant $variant, int $quantity, ?Warehouse $warehouse = null): bool
    {
        return $this->getAvailableStock($variant, $warehouse) >= $quantity;
    }

    public function adjustStock(
        ProductVariant $variant,
        Warehouse $warehouse,
        int $quantity,
        string $type,
        ?string $reason = null,
        ?string $notes = null,
        ?string $referenceType = null,
        ?int $referenceId = null
    ): InventoryMovement {
        return DB::transaction(function () use ($variant, $warehouse, $quantity, $type, $reason, $notes, $referenceType, $referenceId) {
            $inventory = Inventory::byTenant()
                ->forVariant($variant->id)
                ->forWarehouse($warehouse->id)
                ->lockForUpdate()
                ->first();

            // Create if not exists (for additions only)
            if (!$inventory) {
                if (!in_array($type, [
                    InventoryMovement::TYPE_ADDITION,
                    InventoryMovement::TYPE_RETURN,
                    InventoryMovement::TYPE_TRANSFER_IN,
                    InventoryMovement::TYPE_SYNC,
                    InventoryMovement::TYPE_INITIAL,
                ])) {
                    throw new \Exception("Inventory not found for variant {$variant->id} in warehouse {$warehouse->id}");
                }
                $inventory = Inventory::create([
                    'tenant_id' => tenant()->id,
                    'variant_id' => $variant->id,
                    'warehouse_id' => $warehouse->id,
                    'quantity' => 0,
                    'reserved_quantity' => 0,
                    'low_stock_threshold' => 10,
                ]);
            }

            $quantityBefore = $inventory->quantity;

            $isAddition = in_array($type, [
                InventoryMovement::TYPE_ADDITION,
                InventoryMovement::TYPE_RETURN,
                InventoryMovement::TYPE_TRANSFER_IN,
                InventoryMovement::TYPE_SYNC,
                InventoryMovement::TYPE_INITIAL,
            ]);

            if ($isAddition) {
                $inventory->increment('quantity', $quantity);
            } else {
                // Atomic decrement with check to prevent negative stock
                $updated = DB::table('inventory')
                    ->where('id', $inventory->id)
                    ->where('quantity', '>=', $quantity)
                    ->decrement('quantity', $quantity);

                if ($updated === 0) {
                    throw new \Exception("Insufficient stock. Current: {$inventory->quantity}, Requested: {$quantity}");
                }
                $inventory->refresh();
            }

            $quantityAfter = $inventory->quantity;

            return InventoryMovement::create([
                'tenant_id' => tenant()->id,
                'variant_id' => $variant->id,
                'warehouse_id' => $warehouse->id,
                'type' => $type,
                'quantity_before' => $quantityBefore,
                'quantity_change' => $quantity,
                'quantity_after' => $quantityAfter,
                'reason' => $reason,
                'notes' => $notes,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'created_by' => auth()->id(),
            ]);
        });
    }

    public function reserveStock(
        ProductVariant $variant,
        Warehouse $warehouse,
        int $quantity,
        string $referenceType,
        int $referenceId,
        ?int $reservationTimeoutMinutes = null
    ): void {
        // Default reservation timeout: 30 minutes (configurable per store)
        $timeoutMinutes = $reservationTimeoutMinutes ?? config('inventory.reservation_timeout_minutes', 30);

        DB::transaction(function () use ($variant, $warehouse, $quantity, $referenceType, $referenceId, $timeoutMinutes) {
            // Row-level locking to prevent overselling (INV-02)
            // Lock the inventory row to prevent concurrent reservations
            $inventory = Inventory::byTenant()
                ->forVariant($variant->id)
                ->forWarehouse($warehouse->id)
                ->lockForUpdate()
                ->first();

            if (!$inventory) {
                throw new \Exception("Inventory not found for variant {$variant->id} in warehouse {$warehouse->id}");
            }

            // Check available stock with lock held (prevents race condition)
            $available = $inventory->quantity - $inventory->reserved_quantity;
            if ($quantity > $available) {
                throw new \Exception("Insufficient stock for reservation. Available: {$available}, Requested: {$quantity}");
            }

            $inventory->increment('reserved_quantity', $quantity);
            $inventory->refresh();

            $reservedUntil = $timeoutMinutes > 0 ? now()->addMinutes($timeoutMinutes) : null;

            InventoryMovement::create([
                'tenant_id' => tenant()->id,
                'variant_id' => $variant->id,
                'warehouse_id' => $warehouse->id,
                'type' => InventoryMovement::TYPE_ORDER,
                'quantity_before' => $inventory->quantity,
                'quantity_change' => $quantity,
                'quantity_after' => $inventory->quantity,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'reason' => 'Stock reserved for order',
                'reserved_until' => $reservedUntil,
                'created_by' => auth()->id(),
            ]);
        });
    }

    public function releaseStock(
        ProductVariant $variant,
        Warehouse $warehouse,
        int $quantity,
        string $referenceType,
        int $referenceId
    ): void {
        DB::transaction(function () use ($variant, $warehouse, $quantity, $referenceType, $referenceId) {
            $inventory = $this->getOrCreateInventory($variant, $warehouse);

            $released = min($quantity, $inventory->reserved_quantity);
            $inventory->decrement('reserved_quantity', $released);

            InventoryMovement::create([
                'tenant_id' => tenant()->id,
                'variant_id' => $variant->id,
                'warehouse_id' => $warehouse->id,
                'type' => InventoryMovement::TYPE_ORDER_CANCEL,
                'quantity_before' => $inventory->quantity,
                'quantity_change' => $released,
                'quantity_after' => $inventory->quantity,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'reason' => 'Stock released due to order cancellation',
                'created_by' => auth()->id(),
            ]);
        });
    }

    public function commitStock(
        ProductVariant $variant,
        Warehouse $warehouse,
        int $quantity,
        string $referenceType,
        int $referenceId
    ): void {
        DB::transaction(function () use ($variant, $warehouse, $quantity, $referenceType, $referenceId) {
            // Row-level locking to prevent race conditions
            $inventory = Inventory::byTenant()
                ->forVariant($variant->id)
                ->forWarehouse($warehouse->id)
                ->lockForUpdate()
                ->first();

            if (!$inventory) {
                throw new \Exception("Inventory not found for variant {$variant->id} in warehouse {$warehouse->id}");
            }

            $toCommit = min($quantity, $inventory->reserved_quantity);

            // Atomic decrement for both quantity and reserved_quantity
            DB::table('inventory')
                ->where('id', $inventory->id)
                ->where('reserved_quantity', '>=', $toCommit)
                ->update([
                    'quantity' => DB::raw('quantity - ' . $toCommit),
                    'reserved_quantity' => DB::raw('reserved_quantity - ' . $toCommit),
                ]);

            $inventory->refresh();

            InventoryMovement::create([
                'tenant_id' => tenant()->id,
                'variant_id' => $variant->id,
                'warehouse_id' => $warehouse->id,
                'type' => InventoryMovement::TYPE_ORDER,
                'quantity_before' => $inventory->quantity + $toCommit,
                'quantity_change' => $toCommit,
                'quantity_after' => $inventory->quantity,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'reason' => 'Stock committed (order fulfilled)',
                'created_by' => auth()->id(),
            ]);
        });
    }

    public function transferStock(
        ProductVariant $variant,
        Warehouse $fromWarehouse,
        Warehouse $toWarehouse,
        int $quantity,
        ?string $notes = null
    ): array {
        return DB::transaction(function () use ($variant, $fromWarehouse, $toWarehouse, $quantity, $notes) {
            $fromInventory = Inventory::byTenant()
                ->forVariant($variant->id)
                ->forWarehouse($fromWarehouse->id)
                ->first();

            if (!$fromInventory || $fromInventory->available < $quantity) {
                throw new \Exception("Insufficient stock in source warehouse");
            }

            $this->adjustStock(
                $variant,
                $fromWarehouse,
                $quantity,
                InventoryMovement::TYPE_TRANSFER_OUT,
                'Transfer to another warehouse',
                $notes
            );

            $this->adjustStock(
                $variant,
                $toWarehouse,
                $quantity,
                InventoryMovement::TYPE_TRANSFER_IN,
                'Transfer from another warehouse',
                $notes
            );

            return [
                'from_warehouse' => $fromWarehouse->id,
                'to_warehouse' => $toWarehouse->id,
                'quantity' => $quantity,
            ];
        });
    }

    public function getLowStockItems(?int $threshold = null): Collection
    {
        $query = Inventory::byTenant()
            ->lowStock()
            ->with(['variant.product', 'warehouse']);

        if ($threshold !== null) {
            $query->where('low_stock_threshold', '<=', $threshold);
        }

        return $query->get();
    }

    public function getMovements(
        ?ProductVariant $variant = null,
        ?Warehouse $warehouse = null,
        ?string $type = null,
        ?string $startDate = null,
        ?string $endDate = null,
        int $perPage = 20
    ) {
        $query = InventoryMovement::byTenant()
            ->with(['variant.product', 'warehouse', 'creator']);

        if ($variant) {
            $query->forVariant($variant->id);
        }

        if ($warehouse) {
            $query->forWarehouse($warehouse->id);
        }

        if ($type) {
            $query->ofType($type);
        }

        if ($startDate && $endDate) {
            $query->inDateRange($startDate, $endDate);
        }

        return $query->orderBy('created_at', 'desc')->paginate($perPage);
    }

    public function getSummary(): array
    {
        $totalItems = Inventory::byTenant()->count();
        $lowStockItems = Inventory::byTenant()->lowStock()->count();
        $totalValue = Inventory::byTenant()
            ->with('variant')
            ->get()
            ->sum(fn($inv) => $inv->quantity * ($inv->variant->cost_price ?? 0));

        return [
            'total_items' => $totalItems,
            'low_stock_count' => $lowStockItems,
            'total_inventory_value' => round($totalValue, 2),
        ];
    }

    public function allocateForOrder(
        int $variantId,
        int $quantity,
        int $orderId,
        ?int $warehouseId = null
    ): void {
        $variant = ProductVariant::findOrFail($variantId);
        $warehouse = $warehouseId 
            ? Warehouse::findOrFail($warehouseId) 
            : Warehouse::where('tenant_id', tenant()->id)->where('is_default', true)->firstOrFail();

        $this->reserveStock(
            $variant,
            $warehouse,
            $quantity,
            'order',
            $orderId
        );
    }

    public function releaseFromOrder(
        int $variantId,
        int $quantity,
        int $orderId,
        ?int $warehouseId = null
    ): void {
        $variant = ProductVariant::findOrFail($variantId);
        $warehouse = $warehouseId 
            ? Warehouse::findOrFail($warehouseId) 
            : Warehouse::where('tenant_id', tenant()->id)->where('is_default', true)->first();

        if ($warehouse) {
            $this->releaseStock(
                $variant,
                $warehouse,
                $quantity,
                'order',
                $orderId
            );
        }
    }

    public function commitFromOrder(
        int $variantId,
        int $quantity,
        int $orderId,
        ?int $warehouseId = null
    ): void {
        $variant = ProductVariant::findOrFail($variantId);
        $warehouse = $warehouseId 
            ? Warehouse::findOrFail($warehouseId) 
            : Warehouse::where('tenant_id', tenant()->id)->where('is_default', true)->firstOrFail();

        $this->commitStock(
            $variant,
            $warehouse,
            $quantity,
            'order',
            $orderId
        );
    }

    private function getOrCreateInventory(ProductVariant $variant, Warehouse $warehouse): Inventory
    {
        return Inventory::firstOrCreate(
            [
                'tenant_id' => tenant()->id,
                'variant_id' => $variant->id,
                'warehouse_id' => $warehouse->id,
            ],
            [
                'quantity' => 0,
                'reserved_quantity' => 0,
                'low_stock_threshold' => 10,
            ]
        );
    }
}
