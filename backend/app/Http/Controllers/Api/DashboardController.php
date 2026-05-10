<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\Inventory;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class DashboardController extends Controller
{
    /**
     * Get dashboard overview data
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized',
                ], 401);
            }

            $tenantId = $user->tenant_id ?? 1;

        $today = Carbon::today();
        $weekAgo = Carbon::today()->subDays(7);
        $monthStart = Carbon::today()->startOfMonth();
        $lastMonthStart = Carbon::today()->subMonth()->startOfMonth();
        $lastMonthEnd = Carbon::today()->subMonth()->endOfMonth();

            // Orders stats
            $orderStats = $this->getOrderStats($tenantId, $today, $weekAgo, $monthStart, $lastMonthStart, $lastMonthEnd);

            // Revenue stats
            $revenueStats = $this->getRevenueStats($tenantId, $today, $weekAgo, $monthStart, $lastMonthStart, $lastMonthEnd);

            // Products stats
            $productStats = $this->getProductStats($tenantId);

            // Inventory alerts
            $inventoryAlerts = $this->getInventoryAlerts($tenantId);

            // Recent orders
            $recentOrders = [];
            try {
                $recentOrders = Order::where('tenant_id', $tenantId)
                    ->with(['store'])
                    ->orderBy('created_at', 'desc')
                    ->limit(5)
                    ->get()
                    ->map(function ($order) {
                        return [
                            'id' => $order->id,
                            'order_number' => $order->order_number,
                            'customer_name' => $order->customer_name,
                            'total_amount' => $order->total_amount,
                            'status' => $order->status,
                            'source' => $order->source,
                            'store' => $order->store ? [
                                'id' => $order->store->id,
                                'name' => $order->store->name,
                                'platform' => $order->store->platform,
                            ] : null,
                            'created_at' => $order->created_at?->toIso8601String(),
                        ];
                    })->toArray();
            } catch (\Throwable $e) {
                \Log::warning('DashboardController: failed to load recent orders', ['error' => $e->getMessage()]);
                $recentOrders = [];
            }

            // Orders by channel
            $ordersByChannel = [];
            try {
                $ordersByChannel = Order::where('tenant_id', $tenantId)
                    ->where('created_at', '>=', $monthStart)
                    ->selectRaw('source, COUNT(*) as count, SUM(total_amount) as revenue')
                    ->groupBy('source')
                    ->get()
                    ->map(function ($item) {
                        $sourceLabels = [
                            'tiktok' => 'TikTok Shop',
                            'shopee' => 'Shopee',
                            'lazada' => 'Lazada',
                            'manual' => 'Thủ công',
                        ];
                        return [
                            'source' => $item->source,
                            'label' => $sourceLabels[$item->source] ?? $item->source,
                            'orders' => (int) $item->count,
                            'revenue' => (float) $item->revenue,
                        ];
                    })->toArray();
            } catch (\Throwable $e) {
                \Log::warning('DashboardController: failed to load orders by channel', ['error' => $e->getMessage()]);
                $ordersByChannel = [];
            }

            // 7-day revenue trend
            $revenueTrend = [];
            try {
                for ($i = 6; $i >= 0; $i--) {
                    $date = Carbon::today()->subDays($i);
                    $dayRevenue = Order::where('tenant_id', $tenantId)
                        ->whereDate('created_at', $date)
                        ->whereIn('status', ['delivered', 'shipped', 'in_transit', 'processing', 'confirmed', 'pending'])
                        ->sum('total_amount');
                    $revenueTrend[] = [
                        'date' => $date->format('Y-m-d'),
                        'label' => $date->format('d/m'),
                        'revenue' => (float) $dayRevenue,
                    ];
                }
            } catch (\Throwable $e) {
                \Log::warning('DashboardController: failed to load revenue trend', ['error' => $e->getMessage()]);
                $revenueTrend = [];
            }

            // Connected stores summary
            $storesSummary = [];
            try {
                $storesSummary = Store::where('tenant_id', $tenantId)
                    ->where('is_active', true)
                    ->with(['connection' => function ($q) {
                        $q->where('status', 'active');
                    }])
                    ->get()
                    ->map(function ($store) {
                        /** @var \App\Models\StoreConnection|null $connection */
                        $connection = $store->connection()->first();
                        return [
                            'id' => $store->id,
                            'name' => $store->name,
                            'platform' => $store->platform,
                            'is_connected' => $connection && $connection->status === 'active',
                            'orders_count' => $store->orders()->count(),
                            'revenue' => (float) $store->orders()->sum('total_amount'),
                        ];
                    })->toArray();
            } catch (\Throwable $e) {
                \Log::warning('DashboardController: failed to load stores summary', ['error' => $e->getMessage()]);
                $storesSummary = [];
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'orders' => $orderStats,
                    'revenue' => $revenueStats,
                    'products' => $productStats,
                    'inventory_alerts' => $inventoryAlerts,
                    'recent_orders' => $recentOrders,
                    'orders_by_channel' => $ordersByChannel,
                    'revenue_trend' => $revenueTrend,
                    'stores' => $storesSummary,
                ],
            ]);
        } catch (\Throwable $e) {
            \Log::error('DashboardController::index error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to load dashboard data',
                'data' => [
                    'orders' => ['total' => 0, 'today' => 0, 'this_week' => 0, 'this_month' => 0, 'last_month' => 0, 'growth_percent' => 0, 'pending' => 0, 'processing' => 0, 'shipped' => 0, 'delivered' => 0, 'cancelled' => 0],
                    'revenue' => ['total' => 0, 'today' => 0, 'this_week' => 0, 'this_month' => 0, 'last_month' => 0, 'growth_percent' => 0],
                    'products' => ['total' => 0, 'active' => 0],
                    'inventory_alerts' => ['count' => 0, 'items' => []],
                    'recent_orders' => [],
                    'orders_by_channel' => [],
                    'revenue_trend' => [],
                    'stores' => [],
                ],
            ], 200);
        }
    }

    /**
     * Get order statistics
     */
    protected function getOrderStats(int $tenantId, Carbon $today, Carbon $weekAgo, Carbon $monthStart, Carbon $lastMonthStart, Carbon $lastMonthEnd): array
    {
        $total = Order::where('tenant_id', $tenantId)->count();
        $todayCount = Order::where('tenant_id', $tenantId)->whereDate('created_at', $today)->count();
        $weekCount = Order::where('tenant_id', $tenantId)->whereDate('created_at', '>=', $weekAgo)->count();
        $monthCount = Order::where('tenant_id', $tenantId)->whereDate('created_at', '>=', $monthStart)->count();
        $lastMonthCount = Order::where('tenant_id', $tenantId)
            ->whereDate('created_at', '>=', $lastMonthStart)
            ->whereDate('created_at', '<=', $lastMonthEnd)
            ->count();

        $pendingCount = Order::where('tenant_id', $tenantId)->where('status', 'pending')->count();
        $processingCount = Order::where('tenant_id', $tenantId)->whereIn('status', ['confirmed', 'processing', 'awaiting_print'])->count();
        $shippedCount = Order::where('tenant_id', $tenantId)->whereIn('status', ['shipped', 'in_transit', 'picking_up'])->count();
        $deliveredCount = Order::where('tenant_id', $tenantId)->where('status', 'delivered')->count();
        $cancelledCount = Order::where('tenant_id', $tenantId)->where('status', 'cancelled')->count();

        $monthGrowth = $lastMonthCount > 0
            ? round((($monthCount - $lastMonthCount) / $lastMonthCount) * 100, 1)
            : ($monthCount > 0 ? 100 : 0);

        return [
            'total' => $total,
            'today' => $todayCount,
            'this_week' => $weekCount,
            'this_month' => $monthCount,
            'last_month' => $lastMonthCount,
            'growth_percent' => $monthGrowth,
            'pending' => $pendingCount,
            'processing' => $processingCount,
            'shipped' => $shippedCount,
            'delivered' => $deliveredCount,
            'cancelled' => $cancelledCount,
        ];
    }

    /**
     * Get revenue statistics
     */
    protected function getRevenueStats(int $tenantId, Carbon $today, Carbon $weekAgo, Carbon $monthStart, Carbon $lastMonthStart, Carbon $lastMonthEnd): array
    {
        $totalRevenue = Order::where('tenant_id', $tenantId)
            ->whereIn('status', ['delivered', 'shipped', 'in_transit', 'processing', 'confirmed', 'pending'])
            ->sum('total_amount');

        $todayRevenue = Order::where('tenant_id', $tenantId)
            ->whereDate('created_at', $today)
            ->whereIn('status', ['delivered', 'shipped', 'in_transit', 'processing', 'confirmed', 'pending'])
            ->sum('total_amount');

        $weekRevenue = Order::where('tenant_id', $tenantId)
            ->whereDate('created_at', '>=', $weekAgo)
            ->whereIn('status', ['delivered', 'shipped', 'in_transit', 'processing', 'confirmed', 'pending'])
            ->sum('total_amount');

        $monthRevenue = Order::where('tenant_id', $tenantId)
            ->whereDate('created_at', '>=', $monthStart)
            ->whereIn('status', ['delivered', 'shipped', 'in_transit', 'processing', 'confirmed', 'pending'])
            ->sum('total_amount');

        $lastMonthRevenue = Order::where('tenant_id', $tenantId)
            ->whereDate('created_at', '>=', $lastMonthStart)
            ->whereDate('created_at', '<=', $lastMonthEnd)
            ->whereIn('status', ['delivered', 'shipped', 'in_transit', 'processing', 'confirmed', 'pending'])
            ->sum('total_amount');

        $monthGrowth = $lastMonthRevenue > 0
            ? round((($monthRevenue - $lastMonthRevenue) / $lastMonthRevenue) * 100, 1)
            : ($monthRevenue > 0 ? 100 : 0);

        return [
            'total' => (float) $totalRevenue,
            'today' => (float) $todayRevenue,
            'this_week' => (float) $weekRevenue,
            'this_month' => (float) $monthRevenue,
            'last_month' => (float) $lastMonthRevenue,
            'growth_percent' => $monthGrowth,
        ];
    }

    /**
     * Get product statistics
     */
    protected function getProductStats(int $tenantId): array
    {
        $total = Product::where('tenant_id', $tenantId)->count();
        $active = Product::where('tenant_id', $tenantId)
            ->where('status', Product::STATUS_ACTIVE)
            ->count();

        return [
            'total' => $total,
            'active' => $active,
        ];
    }

    /**
     * Get inventory alerts
     */
    protected function getInventoryAlerts(int $tenantId): array
    {
        $alerts = Inventory::where('tenant_id', $tenantId)
            ->whereColumn('quantity', '<=', 'min_stock_level')
            ->where('min_stock_level', '>', 0)
            ->with(['variant:id,sku,product_id', 'variant.product:id,name'])
            ->limit(10)
            ->get()
            ->map(function ($inv) {
                return [
                    'id' => $inv->id,
                    'variant_id' => $inv->variant_id,
                    'sku' => $inv->variant?->sku,
                    'product_name' => $inv->variant?->product?->name ?? 'Unknown',
                    'quantity' => $inv->quantity,
                    'min_stock_level' => $inv->min_stock_level,
                ];
            });

        return [
            'count' => Inventory::where('tenant_id', $tenantId)
                ->whereColumn('quantity', '<=', 'min_stock_level')
                ->where('min_stock_level', '>', 0)
                ->count(),
            'items' => $alerts,
        ];
    }
}
