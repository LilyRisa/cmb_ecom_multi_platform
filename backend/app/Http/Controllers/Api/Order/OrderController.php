<?php

namespace App\Http\Controllers\Api\Order;

use App\Http\Controllers\Controller;
use App\Http\Requests\Order\AddFulfillmentRequest;
use App\Http\Requests\Order\CancelOrderRequest;
use App\Http\Requests\Order\StoreOrderRequest;
use App\Http\Requests\Order\UpdateOrderRequest;
use App\Http\Requests\Order\UpdateOrderStatusRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Fulfillment;
use App\Services\Order\OrderService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    public function __construct(
        private OrderService $orderService,
        private TenantContext $tenantContext
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->only([
            'status', 'source', 'store_id', 'search', 'date_from', 'date_to',
            'min_amount', 'max_amount', 'is_cod'
        ]);
        $perPage = $request->integer('per_page', 20);
        $page = $request->integer('page', 1);

        $orders = $this->orderService->list(
            $this->tenantContext->getTenant(),
            $filters,
            $perPage,
            $page
        );

        return OrderResource::collection($orders);
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $order = $this->orderService->create($this->tenantContext->getTenant(), $request->validated());

        return (new OrderResource($order))
            ->response()
            ->setStatusCode(201);
    }

    public function show(int $id): JsonResponse
    {
        $order = Order::where('tenant_id', $this->tenantContext->getTenant()->id)
            ->with(['store', 'items', 'fulfillment', 'statusHistory'])
            ->findOrFail($id);

        return (new OrderResource($order))->response();
    }

    public function update(UpdateOrderRequest $request, int $id): JsonResponse
    {
        $order = Order::where('tenant_id', $this->tenantContext->getTenant()->id)
            ->findOrFail($id);

        $updatedOrder = $this->orderService->update($order, $request->validated());

        return (new OrderResource($updatedOrder))->response();
    }

    public function destroy(CancelOrderRequest $request, int $id): JsonResponse
    {
        $order = Order::where('tenant_id', $this->tenantContext->getTenant()->id)
            ->findOrFail($id);

        $this->orderService->cancel($order, $request->input('reason', 'Cancelled by user'), auth()->id());

        return response()->json(['success' => true]);
    }

    public function process(Request $request, int $id): JsonResponse
    {
        $order = Order::where('tenant_id', $this->tenantContext->getTenant()->id)
            ->findOrFail($id);

        $processedOrder = $this->orderService->processOrder($order, auth()->id());

        return (new OrderResource($processedOrder))->response();
    }

    public function updateStatus(UpdateOrderStatusRequest $request, int $id): JsonResponse
    {
        $order = Order::where('tenant_id', $this->tenantContext->getTenant()->id)
            ->findOrFail($id);

        $updatedOrder = $this->orderService->updateStatus(
            $order,
            $request->input('status'),
            $request->input('notes'),
            auth()->id()
        );

        return (new OrderResource($updatedOrder))->response();
    }

    public function cancel(CancelOrderRequest $request, int $id): JsonResponse
    {
        $order = Order::where('tenant_id', $this->tenantContext->getTenant()->id)
            ->findOrFail($id);

        $cancelledOrder = $this->orderService->cancel(
            $order,
            $request->input('reason'),
            auth()->id()
        );

        return (new OrderResource($cancelledOrder))->response();
    }

    public function timeline(int $id): JsonResponse
    {
        $order = Order::where('tenant_id', $this->tenantContext->getTenant()->id)
            ->findOrFail($id);

        $timeline = $this->orderService->getTimeline($order);

        return response()->json([
            'data' => $timeline->map(fn($item) => [
                'id' => $item->id,
                'from_status' => $item->from_status,
                'to_status' => $item->to_status,
                'notes' => $item->notes,
                'changed_by' => $item->changedBy?->name,
                'created_at' => $item->created_at->toIso8601String(),
            ]),
        ]);
    }

    public function addFulfillment(AddFulfillmentRequest $request, int $id): JsonResponse
    {
        $order = Order::where('tenant_id', $this->tenantContext->getTenant()->id)
            ->findOrFail($id);

        $data = $request->validated();
        $data['changed_by'] = auth()->id();

        $fulfillment = $this->orderService->addFulfillment($order, $data);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $fulfillment->id,
                'order_id' => $fulfillment->order_id,
                'tracking_number' => $fulfillment->tracking_number,
                'carrier' => $fulfillment->carrier,
                'shipping_method' => $fulfillment->shipping_method,
                'label_url' => $fulfillment->label_url,
                'tracking_url' => $fulfillment->tracking_url,
                'shipped_at' => $fulfillment->shipped_at?->toIso8601String(),
                'delivered_at' => $fulfillment->delivered_at?->toIso8601String(),
                'created_at' => $fulfillment->created_at->toIso8601String(),
            ],
        ]);
    }

    public function tracking(int $id): JsonResponse
    {
        $order = Order::where('tenant_id', $this->tenantContext->getTenant()->id)
            ->with('fulfillment')
            ->findOrFail($id);

        if (!$order->fulfillment) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'NO_TRACKING_INFO',
                    'message' => 'No tracking information available',
                ],
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'tracking_number' => $order->fulfillment->tracking_number,
                'carrier' => $order->fulfillment->carrier,
                'shipping_method' => $order->fulfillment->shipping_method,
                'tracking_url' => $order->fulfillment->tracking_url,
                'shipped_at' => $order->fulfillment->shipped_at?->toIso8601String(),
                'delivered_at' => $order->fulfillment->delivered_at?->toIso8601String(),
                'status' => $order->status,
            ],
        ]);
    }

    public function stats(Request $request): JsonResponse
    {
        try {
            $startDate = $request->input('start_date');
            $endDate = $request->input('end_date');

            $stats = $this->orderService->getStats($this->tenantContext->getTenant(), $startDate, $endDate);

            return response()->json([
                'success' => true,
                'data' => $stats,
            ]);
        } catch (\Throwable $e) {
            \Log::error('OrderController::stats error', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => true,
                'data' => [
                    'total' => 0,
                    'today' => 0,
                    'this_week' => 0,
                    'this_month' => 0,
                    'pending' => 0,
                    'processing' => 0,
                    'shipped' => 0,
                    'delivered' => 0,
                    'cancelled' => 0,
                ],
            ], 200);
        }
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $request->only(['status', 'source', 'store_id', 'date_from', 'date_to']);
        $orders = $this->orderService->list($this->tenantContext->getTenant(), $filters, 10000, 1);

        return response()->streamDownload(function () use ($orders) {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                'Order Number',
                'External Order ID',
                'Platform',
                'Status',
                'Customer Name',
                'Customer Phone',
                'Customer Email',
                'Shipping Address',
                'Subtotal',
                'Discount',
                'Shipping',
                'Tax',
                'Total',
                'Currency',
                'Is COD',
                'Order Date',
                'Paid At',
                'Shipped At',
                'Delivered At',
                'Tracking Number',
                'Notes',
            ]);

            foreach ($orders as $order) {
                $shippingAddress = is_array($order->shipping_address)
                    ? ($order->shipping_address['full_address'] ?? '')
                    : '';

                fputcsv($handle, [
                    $order->order_number,
                    $order->external_order_id ?? '',
                    $order->source ?? '',
                    $order->status,
                    $order->customer_name ?? '',
                    $order->customer_phone ?? '',
                    $order->customer_email ?? '',
                    $shippingAddress,
                    $order->subtotal,
                    $order->discount_amount,
                    $order->shipping_amount,
                    $order->tax_amount,
                    $order->total_amount,
                    $order->currency ?? 'VND',
                    $order->is_cod() ? 'Yes' : 'No',
                    $order->order_date?->toDateString(),
                    $order->paid_at?->toIso8601String(),
                    $order->shipped_at?->toIso8601String(),
                    $order->delivered_at?->toIso8601String(),
                    $order->fulfillment?->tracking_number ?? '',
                    $order->customer_notes ?? '',
                ]);
            }

            fclose($handle);
        }, 'orders-export-' . date('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    public function bulkUpdateStatus(Request $request): JsonResponse
    {
        $request->validate([
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'integer|exists:orders,id',
            'status' => 'required|string|in:pending,confirmed,processing,shipped,delivered,cancelled',
        ]);

        $orderIds = $request->input('order_ids');
        $status = $request->input('status');
        $updated = 0;

        $tenantId = $this->tenantContext->getTenant()->id;

        $orders = Order::whereIn('id', $orderIds)
            ->where('tenant_id', $tenantId)
            ->get();

        foreach ($orders as $order) {
            if ($order->canChangeStatus($status)) {
                $this->orderService->updateStatus($order, $status, 'Bulk update', auth()->id());
                $updated++;
            }
        }

        return response()->json([
            'success' => true,
            'data' => ['updated' => $updated],
        ]);
    }

    public function bulkPrintWaybill(Request $request): StreamedResponse
    {
        $request->validate([
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'integer|exists:orders,id',
        ]);

        $orderIds = $request->input('order_ids');
        $tenantId = $this->tenantContext->getTenant()->id;

        $orders = Order::whereIn('id', $orderIds)
            ->where('tenant_id', $tenantId)
            ->with('fulfillment')
            ->get();

        $waybills = $orders->map(function ($order) {
            return [
                'order_number' => $order->order_number,
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer_phone,
                'shipping_address' => is_array($order->shipping_address)
                    ? ($order->shipping_address['full_address'] ?? '')
                    : '',
                'tracking_number' => $order->fulfillment?->tracking_number ?? 'N/A',
                'carrier' => $order->fulfillment?->carrier ?? 'N/A',
            ];
        });

        return response()->streamDownload(function () use ($waybills) {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                'Order Number',
                'Customer Name',
                'Phone',
                'Address',
                'Tracking Number',
                'Carrier',
            ]);

            foreach ($waybills as $waybill) {
                fputcsv($handle, array_values($waybill));
            }

            fclose($handle);
        }, 'waybills-' . date('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    public function splitOrder(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'required|integer|exists:order_items,id',
            'items.*.quantity' => 'required|integer|min:1',
        ]);

        $tenantId = $this->tenantContext->getTenant()->id;

        $originalOrder = Order::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->with('items')
            ->firstOrFail();

        if ($originalOrder->status !== Order::STATUS_PENDING) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'INVALID_ORDER_STATUS',
                    'message' => 'Only pending orders can be split',
                ],
            ], 400);
        }

        $splitItems = $request->input('items');

        return DB::transaction(function () use ($originalOrder, $splitItems, $tenantId) {
            $splitItemIds = array_column($splitItems, 'item_id');
            $remainingItemIds = array_diff(
                $originalOrder->items->pluck('id')->toArray(),
                $splitItemIds
            );

            $newOrder = $originalOrder->replicate();
            $newOrder->tenant_id = $tenantId;
            $newOrder->order_number = $this->orderService->generateOrderNumber($tenantId);
            $newOrder->status = Order::STATUS_PENDING;
            $newOrder->save();

            foreach ($splitItems as $splitItem) {
                $item = OrderItem::find($splitItem['item_id']);
                if ($item && $item->order_id === $originalOrder->id) {
                    $newItem = $item->replicate();
                    $newItem->order_id = $newOrder->id;
                    $newItem->quantity = $splitItem['quantity'];
                    $newItem->total_amount = $newItem->unit_price * $splitItem['quantity'];
                    $newItem->save();

                    $item->quantity = $item->quantity - $splitItem['quantity'];
                    $item->total_amount = $item->unit_price * $item->quantity;
                    $item->save();
                }
            }

            $this->recalculateOrderTotal($originalOrder);
            $this->recalculateOrderTotal($newOrder);

            return response()->json([
                'success' => true,
                'data' => [
                    'original_order' => [
                        'id' => $originalOrder->fresh(['items'])->id,
                        'order_number' => $originalOrder->fresh(['items'])->order_number,
                        'status' => $originalOrder->fresh(['items'])->status,
                        'items' => $originalOrder->fresh(['items'])->items->map(fn($i) => [
                            'id' => $i->id,
                            'product_name' => $i->product_name,
                            'sku' => $i->sku,
                            'quantity' => $i->quantity,
                            'unit_price' => (float) $i->unit_price,
                            'total_amount' => (float) $i->total_amount,
                        ]),
                        'total_amount' => (float) $originalOrder->fresh(['items'])->total_amount,
                    ],
                    'new_order' => [
                        'id' => $newOrder->fresh(['items'])->id,
                        'order_number' => $newOrder->fresh(['items'])->order_number,
                        'status' => $newOrder->fresh(['items'])->status,
                        'items' => $newOrder->fresh(['items'])->items->map(fn($i) => [
                            'id' => $i->id,
                            'product_name' => $i->product_name,
                            'sku' => $i->sku,
                            'quantity' => $i->quantity,
                            'unit_price' => (float) $i->unit_price,
                            'total_amount' => (float) $i->total_amount,
                        ]),
                        'total_amount' => (float) $newOrder->fresh(['items'])->total_amount,
                    ],
                ],
            ]);
        });
    }

    protected function recalculateOrderTotal(Order $order): void
    {
        $subtotal = $order->items->sum('total_amount');
        $order->update([
            'subtotal' => $subtotal,
            'total_amount' => $subtotal + $order->shipping_amount - $order->discount_amount,
        ]);
    }
}
