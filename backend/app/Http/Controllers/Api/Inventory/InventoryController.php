<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\AdjustStockRequest;
use App\Http\Requests\Inventory\TransferStockRequest;
use App\Http\Requests\Warehouse\StoreWarehouseRequest;
use App\Http\Requests\Warehouse\UpdateWarehouseRequest;
use App\Models\Inventory;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventoryController extends Controller
{
    public function __construct(
        private InventoryService $inventoryService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'warehouse_id' => 'nullable|integer|exists:warehouses,id',
            'variant_id' => 'nullable|integer|exists:product_variants,id',
            'low_stock' => 'nullable|boolean',
        ]);

        $query = Inventory::byTenant()->with(['variant.product', 'warehouse']);

        if ($request->filled('warehouse_id')) {
            $query->forWarehouse($request->warehouse_id);
        }

        if ($request->filled('variant_id')) {
            $query->forVariant($request->variant_id);
        }

        if ($request->boolean('low_stock')) {
            $query->lowStock();
        }

        $inventory = $query->paginate($request->input('per_page', 20));

        return response()->json([
            'success' => true,
            'data' => $inventory->items(),
            'meta' => [
                'current_page' => $inventory->currentPage(),
                'last_page' => $inventory->lastPage(),
                'per_page' => $inventory->perPage(),
                'total' => $inventory->total(),
            ],
        ]);
    }

    public function summary(): JsonResponse
    {
        $summary = $this->inventoryService->getSummary();

        return response()->json([
            'success' => true,
            'data' => $summary,
        ]);
    }

    public function lowStock(Request $request): JsonResponse
    {
        $threshold = $request->input('threshold');
        $items = $this->inventoryService->getLowStockItems($threshold ? (int) $threshold : null);

        return response()->json([
            'success' => true,
            'data' => $items,
        ]);
    }

    public function adjustStock(AdjustStockRequest $request): JsonResponse
    {
        $variant = ProductVariant::byTenant()->findOrFail($request->variant_id);
        $warehouse = Warehouse::byTenant()->findOrFail($request->warehouse_id);

        try {
            $movement = $this->inventoryService->adjustStock(
                $variant,
                $warehouse,
                $request->quantity,
                $request->type,
                $request->reason,
                $request->notes
            );

            return response()->json([
                'success' => true,
                'data' => $movement->load(['variant.product', 'warehouse']),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to adjust stock',
            ], 422);
        }
    }

    public function transferStock(TransferStockRequest $request): JsonResponse
    {
        $variant = ProductVariant::byTenant()->findOrFail($request->variant_id);
        $fromWarehouse = Warehouse::byTenant()->findOrFail($request->from_warehouse_id);
        $toWarehouse = Warehouse::byTenant()->findOrFail($request->to_warehouse_id);

        try {
            $result = $this->inventoryService->transferStock(
                $variant,
                $fromWarehouse,
                $toWarehouse,
                $request->quantity,
                $request->notes
            );

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to transfer stock',
            ], 422);
        }
    }

    public function movements(Request $request): JsonResponse
    {
        $request->validate([
            'variant_id' => 'nullable|integer|exists:product_variants,id',
            'warehouse_id' => 'nullable|integer|exists:warehouses,id',
            'type' => 'nullable|string',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        $variant = $request->filled('variant_id')
            ? ProductVariant::byTenant()->find($request->variant_id)
            : null;

        $warehouse = $request->filled('warehouse_id')
            ? Warehouse::byTenant()->find($request->warehouse_id)
            : null;

        $movements = $this->inventoryService->getMovements(
            $variant,
            $warehouse,
            $request->type,
            $request->start_date,
            $request->end_date,
            $request->input('per_page', 20)
        );

        return response()->json([
            'success' => true,
            'data' => $movements->items(),
            'meta' => [
                'current_page' => $movements->currentPage(),
                'last_page' => $movements->lastPage(),
                'per_page' => $movements->perPage(),
                'total' => $movements->total(),
            ],
        ]);
    }

    public function getStock(Request $request, int $variantId): JsonResponse
    {
        $variant = ProductVariant::byTenant()->with(['product', 'inventories.warehouse'])->findOrFail($variantId);

        $warehouseId = $request->input('warehouse_id');
        $warehouse = $warehouseId ? Warehouse::byTenant()->find($warehouseId) : null;

        $stock = $this->inventoryService->getStock($variant, $warehouse);

        return response()->json([
            'success' => true,
            'data' => [
                'variant' => $variant,
                'stock' => $stock,
                'total_quantity' => $stock->sum('quantity'),
                'total_available' => $stock->sum(fn($i) => $i->quantity - $i->reserved_quantity),
            ],
        ]);
    }
}
