<?php

namespace App\Http\Controllers\Api\Product;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\StoreVariantRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Product\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductVariantController extends Controller
{
    public function __construct(
        private ProductService $productService
    ) {}

    public function index(Request $request, int $productId): JsonResponse
    {
        $product = Product::byTenant()->findOrFail($productId);
        $variants = $product->variants()
            ->with(['images', 'inventories.warehouse'])
            ->orderBy('sort_order')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $variants,
        ]);
    }

    public function store(StoreVariantRequest $request, int $productId): JsonResponse
    {
        $product = Product::byTenant()->findOrFail($productId);
        $variant = $this->productService->addVariant($product, $request->validated());

        return response()->json([
            'success' => true,
            'data' => $variant,
        ], 201);
    }

    public function show(int $productId, int $variantId): JsonResponse
    {
        $product = Product::byTenant()->findOrFail($productId);
        $variant = $product->variants()
            ->with(['images', 'inventories.warehouse'])
            ->findOrFail($variantId);

        return response()->json([
            'success' => true,
            'data' => $variant,
        ]);
    }

    public function update(Request $request, int $productId, int $variantId): JsonResponse
    {
        $product = Product::byTenant()->findOrFail($productId);
        $variant = $product->variants()->findOrFail($variantId);

        $request->validate([
            'name' => 'sometimes|string|max:255',
            'sku' => 'nullable|string|max:100',
            'barcode' => 'nullable|string|max:100',
            'cost_price' => 'nullable|numeric|min:0',
            'selling_price' => 'nullable|numeric|min:0',
            'weight' => 'nullable|numeric|min:0',
            'options' => 'nullable|array',
            'is_active' => 'nullable|boolean',
        ]);

        $variant = $this->productService->updateVariant($variant, $request->all());

        return response()->json([
            'success' => true,
            'data' => $variant,
        ]);
    }

    public function destroy(int $productId, int $variantId): JsonResponse
    {
        $product = Product::byTenant()->findOrFail($productId);
        $variant = $product->variants()->findOrFail($variantId);

        if ($variant->inventories()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Không thể xóa biến thể có tồn tại trong kho',
            ], 422);
        }

        $this->productService->deleteVariant($variant);

        return response()->json([
            'success' => true,
        ]);
    }
}
