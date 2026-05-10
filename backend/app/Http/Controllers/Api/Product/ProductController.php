<?php

namespace App\Http\Controllers\Api\Product;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Requests\Product\StoreVariantRequest;
use App\Models\Product;
use App\Services\Product\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function __construct(
        private ProductService $productService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->only(['status', 'category', 'search']);
        $perPage = $request->input('per_page', 15);

        $products = $this->productService->list($filters, $perPage);

        return response()->json([
            'success' => true,
            'data' => $products->items(),
            'meta' => [
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'per_page' => $products->perPage(),
                'total' => $products->total(),
            ],
        ]);
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = $this->productService->create($request->validated());

        return response()->json([
            'success' => true,
            'data' => $product->load(['variants', 'images']),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $product = Product::byTenant()->with(['variants', 'images', 'variants.inventories'])->findOrFail($id);
        $stockSummary = $this->productService->getStockSummary($product);

        return response()->json([
            'success' => true,
            'data' => $product,
            'stock_summary' => $stockSummary,
        ]);
    }

    public function update(UpdateProductRequest $request, int $id): JsonResponse
    {
        $product = Product::byTenant()->findOrFail($id);
        $product = $this->productService->update($product, $request->validated());

        return response()->json([
            'success' => true,
            'data' => $product->load(['variants', 'images']),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $product = Product::byTenant()->findOrFail($id);

        if ($product->variants()->withTrashed()->count() > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Không thể xóa sản phẩm có biến thể. Hãy xóa biến thể trước.',
            ], 422);
        }

        $this->productService->delete($product);

        return response()->json([
            'success' => true,
        ]);
    }

    public function duplicate(int $id): JsonResponse
    {
        $product = Product::byTenant()->with(['variants', 'images'])->findOrFail($id);
        $newProduct = $this->productService->duplicate($product);

        return response()->json([
            'success' => true,
            'data' => $newProduct,
        ], 201);
    }

    public function categories(): JsonResponse
    {
        $categories = Product::byTenant()
            ->whereNotNull('category')
            ->distinct()
            ->pluck('category')
            ->toArray();

        return response()->json([
            'success' => true,
            'data' => $categories,
        ]);
    }

    public function generateVariants(Request $request, int $id): JsonResponse
    {
        $product = Product::byTenant()->findOrFail($id);

        $request->validate([
            'options' => 'required|array',
            'options.*' => 'required|array',
        ]);

        $variants = $this->productService->generateVariants($product, $request->input('options'));

        return response()->json([
            'success' => true,
            'data' => $variants,
        ]);
    }

    public function addVariant(StoreVariantRequest $request, int $id): JsonResponse
    {
        $product = Product::byTenant()->findOrFail($id);
        $variant = $this->productService->addVariant($product, $request->validated());

        return response()->json([
            'success' => true,
            'data' => $variant,
        ], 201);
    }

    public function updateVariant(Request $request, int $id, int $variantId): JsonResponse
    {
        $product = Product::byTenant()->findOrFail($id);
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

    public function deleteVariant(int $id, int $variantId): JsonResponse
    {
        $product = Product::byTenant()->findOrFail($id);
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

    public function addImages(Request $request, int $id): JsonResponse
    {
        $product = Product::byTenant()->findOrFail($id);

        $request->validate([
            'images' => 'required|array',
            'images.*' => 'required|url|max:1000',
            'primary_index' => 'nullable|integer|min:0',
        ]);

        $this->productService->syncImages($product, $request->input('images'), $request->input('primary_index'));

        return response()->json([
            'success' => true,
            'data' => $product->fresh('images'),
        ]);
    }

    public function deleteImage(int $id, int $imageId): JsonResponse
    {
        $product = Product::byTenant()->findOrFail($id);
        $image = $product->images()->findOrFail($imageId);
        $image->delete();

        if ($image->is_primary) {
            $newPrimary = $product->images()->first();
            if ($newPrimary) {
                $newPrimary->update(['is_primary' => true]);
            }
        }

        return response()->json([
            'success' => true,
        ]);
    }

    public function setPrimaryImage(int $id, int $imageId): JsonResponse
    {
        $product = Product::byTenant()->findOrFail($id);
        $image = $product->images()->findOrFail($imageId);

        $product->images()->update(['is_primary' => false]);
        $image->update(['is_primary' => true]);

        return response()->json([
            'success' => true,
        ]);
    }
}
