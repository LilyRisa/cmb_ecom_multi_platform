<?php

namespace App\Http\Controllers\Api\Product;

use App\Http\Controllers\Controller;
use App\Models\ProductPlatformMapping;
use App\Models\ProductVariant;
use App\Services\Product\ProductPlatformMappingService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductPlatformMappingController extends Controller
{
    public function __construct(
        private ProductPlatformMappingService $mappingService,
        private TenantContext $tenantContext
    ) {}

    /**
     * Lấy danh sách mappings
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = $request->integer('per_page', 20);
        $platform = $request->input('platform');
        $status = $request->input('status');
        $search = $request->input('search');

        $tenantId = $this->tenantContext->getTenant()->id;

        $query = ProductPlatformMapping::where('tenant_id', $tenantId)
            ->with(['productVariant.product']);

        if ($platform) {
            $query->where('platform', $platform);
        }

        if ($status) {
            $query->where('status', $status);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('platform_product_name', 'like', "%{$search}%")
                    ->orWhere('platform_sku', 'like', "%{$search}%")
                    ->orWhereHas('productVariant', function ($qv) use ($search) {
                        $qv->where('sku', 'like', "%{$search}%")
                            ->orWhereHas('product', function ($qp) use ($search) {
                                $qp->where('name', 'like', "%{$search}%");
                            });
                    });
            });
        }

        $mappings = $query->orderBy('created_at', 'desc')->paginate($perPage);

        return response()->json([
            'data' => $mappings->items(),
            'meta' => [
                'current_page' => $mappings->currentPage(),
                'last_page' => $mappings->lastPage(),
                'per_page' => $mappings->perPage(),
                'total' => $mappings->total(),
            ],
        ]);
    }

    /**
     * Lấy chi tiết một mapping
     */
    public function show(int $id): JsonResponse
    {
        $tenantId = $this->tenantContext->getTenant()->id;

        $mapping = ProductPlatformMapping::where('tenant_id', $tenantId)
            ->with(['productVariant.product', 'syncLogs'])
            ->findOrFail($id);

        return response()->json([
            'data' => [
                'id' => $mapping->id,
                'platform' => $mapping->platform,
                'platform_label' => $mapping->getPlatformLabel(),
                'product_variant' => $mapping->productVariant ? [
                    'id' => $mapping->productVariant->id,
                    'sku' => $mapping->productVariant->sku,
                    'name' => $mapping->productVariant->name,
                    'product_name' => $mapping->productVariant->product?->name,
                ] : null,
                'platform_product_id' => $mapping->platform_product_id,
                'platform_variant_id' => $mapping->platform_variant_id,
                'platform_sku' => $mapping->platform_sku,
                'platform_product_name' => $mapping->platform_product_name,
                'platform_price' => $mapping->platform_price,
                'platform_stock' => $mapping->platform_stock,
                'status' => $mapping->status,
                'match_type' => $mapping->match_type,
                'match_confidence' => $mapping->match_confidence,
                'last_synced_at' => $mapping->last_synced_at?->toIso8601String(),
                'error_message' => $mapping->error_message,
                'platform_data' => $mapping->platform_data,
                'settings' => $mapping->settings,
                'created_at' => $mapping->created_at->toIso8601String(),
                'updated_at' => $mapping->updated_at->toIso8601String(),
            ],
        ]);
    }

    /**
     * Tạo mapping mới
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'product_variant_id' => 'required|integer|exists:product_variants,id',
            'platform' => 'required|string|in:tiktok,shopee,lazada,amazon,tiki',
            'platform_product_id' => 'nullable|string|max:255',
            'platform_variant_id' => 'required|string|max:255',
            'platform_sku' => 'nullable|string|max:255',
            'platform_product_name' => 'nullable|string|max:500',
            'platform_price' => 'nullable|numeric|min:0',
            'platform_stock' => 'nullable|integer|min:0',
            'settings' => 'nullable|array',
        ]);

        $tenantId = $this->tenantContext->getTenant()->id;

        // Kiểm tra xem đã có mapping chưa
        $existing = ProductPlatformMapping::where('tenant_id', $tenantId)
            ->where('platform', $request->input('platform'))
            ->where('platform_variant_id', $request->input('platform_variant_id'))
            ->first();

        if ($existing) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'MAPPING_EXISTS',
                    'message' => 'Mapping already exists for this platform variant',
                ],
            ], 400);
        }

        $mapping = $this->mappingService->createOrUpdateMapping(
            $tenantId,
            $request->input('product_variant_id'),
            $request->input('platform'),
            $request->input('platform_variant_id'),
            [
                'product_id' => $request->input('platform_product_id'),
                'sku' => $request->input('platform_sku'),
                'name' => $request->input('platform_product_name'),
                'price' => $request->input('platform_price'),
                'stock' => $request->input('platform_stock'),
            ],
            'manual'
        );

        if ($request->has('settings')) {
            $mapping->update(['settings' => $request->input('settings')]);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $mapping->id,
                'platform' => $mapping->platform,
                'platform_variant_id' => $mapping->platform_variant_id,
            ],
        ], 201);
    }

    /**
     * Cập nhật mapping
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'product_variant_id' => 'nullable|integer|exists:product_variants,id',
            'platform_product_id' => 'nullable|string|max:255',
            'platform_variant_id' => 'nullable|string|max:255',
            'platform_sku' => 'nullable|string|max:255',
            'platform_product_name' => 'nullable|string|max:500',
            'platform_price' => 'nullable|numeric|min:0',
            'platform_stock' => 'nullable|integer|min:0',
            'status' => 'nullable|string|in:active,inactive,syncing,error',
            'settings' => 'nullable|array',
        ]);

        $tenantId = $this->tenantContext->getTenant()->id;

        $mapping = ProductPlatformMapping::where('tenant_id', $tenantId)->findOrFail($id);

        $updateData = array_filter([
            'product_variant_id' => $request->input('product_variant_id'),
            'platform_product_id' => $request->input('platform_product_id'),
            'platform_variant_id' => $request->input('platform_variant_id'),
            'platform_sku' => $request->input('platform_sku'),
            'platform_product_name' => $request->input('platform_product_name'),
            'platform_price' => $request->input('platform_price'),
            'platform_stock' => $request->input('platform_stock'),
            'status' => $request->input('status'),
        ], fn($v) => $v !== null);

        $mapping->update($updateData);

        if ($request->has('settings')) {
            $mapping->update(['settings' => $request->input('settings')]);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $mapping->id,
            ],
        ]);
    }

    /**
     * Xóa mapping
     */
    public function destroy(int $id): JsonResponse
    {
        $tenantId = $this->tenantContext->getTenant()->id;

        $mapping = ProductPlatformMapping::where('tenant_id', $tenantId)->findOrFail($id);
        $mapping->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Tìm kiếm và ghép nối tự động
     */
    public function autoMatch(Request $request): JsonResponse
    {
        $request->validate([
            'platform' => 'required|string|in:tiktok,shopee,lazada,amazon,tiki',
            'products' => 'required|array|min:1',
            'products.*.variant_id' => 'required|string',
            'products.*.sku' => 'nullable|string',
            'products.*.name' => 'nullable|string',
            'match_type' => 'nullable|string|in:sku,name,barcode',
            'min_confidence' => 'nullable|numeric|min:0|max:100',
        ]);

        $tenantId = $this->tenantContext->getTenant()->id;
        $platform = $request->input('platform');
        $products = $request->input('products');
        $matchType = $request->input('match_type', 'sku');
        $minConfidence = $request->input('min_confidence', 70);

        $results = $this->mappingService->bulkMatch(
            $tenantId,
            $platform,
            $products,
            $matchType,
            $minConfidence
        );

        return response()->json([
            'success' => true,
            'data' => $results,
        ]);
    }

    /**
     * Lấy danh sách sản phẩm chưa được map trên một platform
     */
    public function unmappedProducts(Request $request): JsonResponse
    {
        $request->validate([
            'platform' => 'required|string|in:tiktok,shopee,lazada,amazon,tiki',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $tenantId = $this->tenantContext->getTenant()->id;
        $platform = $request->input('platform');
        $perPage = $request->integer('per_page', 20);

        // Lấy các variant đã được map
        $mappedVariantIds = ProductPlatformMapping::where('tenant_id', $tenantId)
            ->where('platform', $platform)
            ->pluck('product_variant_id')
            ->toArray();

        // Lấy các variant chưa được map
        $variants = ProductVariant::whereHas('product', function ($q) use ($tenantId) {
            $q->where('tenant_id', $tenantId);
        })
            ->whereNotIn('id', $mappedVariantIds)
            ->with('product')
            ->paginate($perPage);

        return response()->json([
            'data' => $variants->items(),
            'meta' => [
                'current_page' => $variants->currentPage(),
                'last_page' => $variants->lastPage(),
                'per_page' => $variants->perPage(),
                'total' => $variants->total(),
            ],
        ]);
    }

    /**
     * Lấy thống kê mapping
     */
    public function stats(): JsonResponse
    {
        $tenantId = $this->tenantContext->getTenant()->id;
        $stats = $this->mappingService->getStats($tenantId);

        return response()->json([
            'data' => $stats,
        ]);
    }

    /**
     * Cập nhật stock trên platform
     */
    public function syncStock(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'stock' => 'required|integer|min:0',
        ]);

        $tenantId = $this->tenantContext->getTenant()->id;

        $mapping = ProductPlatformMapping::where('tenant_id', $tenantId)->findOrFail($id);

        $success = $this->mappingService->syncStockToPlatform($mapping, $request->input('stock'));

        return response()->json([
            'success' => $success,
            'data' => [
                'success' => $success,
                'platform_stock' => $mapping->platform_stock,
            ],
        ]);
    }

    /**
     * Cập nhật giá trên platform
     */
    public function syncPrice(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'price' => 'required|numeric|min:0',
        ]);

        $tenantId = $this->tenantContext->getTenant()->id;

        $mapping = ProductPlatformMapping::where('tenant_id', $tenantId)->findOrFail($id);

        $success = $this->mappingService->syncPriceToPlatform($mapping, $request->input('price'));

        return response()->json([
            'success' => $success,
            'data' => [
                'success' => $success,
                'platform_price' => $mapping->platform_price,
            ],
        ]);
    }

    /**
     * Lấy mapping theo variant ID
     */
    public function getByVariant(int $variantId): JsonResponse
    {
        $tenantId = $this->tenantContext->getTenant()->id;

        $mappings = ProductPlatformMapping::where('tenant_id', $tenantId)
            ->where('product_variant_id', $variantId)
            ->get();

        return response()->json([
            'data' => $mappings->map(fn($m) => [
                'id' => $m->id,
                'platform' => $m->platform,
                'platform_label' => $m->getPlatformLabel(),
                'platform_variant_id' => $m->platform_variant_id,
                'platform_sku' => $m->platform_sku,
                'status' => $m->status,
            ]),
        ]);
    }
}
