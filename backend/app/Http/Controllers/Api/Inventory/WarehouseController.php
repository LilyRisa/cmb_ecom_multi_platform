<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Warehouse\StoreWarehouseRequest;
use App\Http\Requests\Warehouse\UpdateWarehouseRequest;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WarehouseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Warehouse::byTenant();

        if ($request->has('active_only')) {
            $query->active();
        }

        $warehouses = $query->orderBy('is_default', 'desc')
            ->orderBy('name')
            ->paginate($request->input('per_page', 20));

        return response()->json([
            'success' => true,
            'data' => $warehouses->items(),
            'meta' => [
                'current_page' => $warehouses->currentPage(),
                'last_page' => $warehouses->lastPage(),
                'per_page' => $warehouses->perPage(),
                'total' => $warehouses->total(),
            ],
        ]);
    }

    public function store(StoreWarehouseRequest $request): JsonResponse
    {
        $warehouse = Warehouse::create([
            'tenant_id' => tenant()->id,
            'name' => $request->name,
            'code' => $request->code,
            'address' => $request->address,
            'city' => $request->city,
            'province' => $request->province,
            'postal_code' => $request->postal_code,
            'country' => $request->country ?? 'Vietnam',
            'phone' => $request->phone,
            'email' => $request->email,
            'is_default' => $request->boolean('is_default'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return response()->json([
            'success' => true,
            'data' => $warehouse,
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $warehouse = Warehouse::byTenant()->withCount('inventories')->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $warehouse,
        ]);
    }

    public function update(UpdateWarehouseRequest $request, int $id): JsonResponse
    {
        $warehouse = Warehouse::byTenant()->findOrFail($id);
        $warehouse->update($request->validated());

        return response()->json([
            'success' => true,
            'data' => $warehouse->fresh(),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $warehouse = Warehouse::byTenant()->findOrFail($id);

        if ($warehouse->inventories()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Không thể xóa kho hàng còn có sản phẩm',
            ], 422);
        }

        $wasDefault = $warehouse->is_default;
        $warehouse->delete();

        if ($wasDefault) {
            $newDefault = Warehouse::byTenant()->first();
            if ($newDefault) {
                $newDefault->update(['is_default' => true]);
            }
        }

        return response()->json([
            'success' => true,
        ]);
    }

    public function setDefault(int $id): JsonResponse
    {
        $warehouse = Warehouse::byTenant()->findOrFail($id);

        Warehouse::byTenant()->update(['is_default' => false]);
        $warehouse->update(['is_default' => true]);

        return response()->json([
            'success' => true,
        ]);
    }

    public function getDefault(): JsonResponse
    {
        $warehouse = Warehouse::byTenant()->default()->first();

        if (!$warehouse) {
            return response()->json([
                'success' => false,
                'message' => 'Không có kho mặc định',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $warehouse,
        ]);
    }
}
