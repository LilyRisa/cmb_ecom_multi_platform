<?php

namespace App\Http\Controllers\Api\Order;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Order\OrderWorkflowService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderWorkflowController extends Controller
{
    public function __construct(
        private OrderWorkflowService $workflowService,
        private TenantContext $tenantContext
    ) {}

    /**
     * Lấy chi tiết workflow của đơn hàng
     */
    public function show(int $id): JsonResponse
    {
        $order = Order::where('tenant_id', $this->tenantContext->getTenant()->id)
            ->with(['deliveryLogs', 'printLogs'])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => [
                'order' => [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'status' => $order->status,
                    'workflow_status' => $order->workflow_status,
                    'print_status' => $order->print_status,
                    'is_printed' => $order->isPrinted(),
                    'can_print' => $order->canPrint(),
                ],
                'workflow_steps' => $order->getWorkflowSteps(),
                'next_step' => $order->getNextWorkflowStep(),
                'allowed_transitions' => $order->getAllowedTransitions(),
                'delivery_logs' => $order->deliveryLogs->map(fn($log) => [
                    'id' => $log->id,
                    'event_type' => $log->event_type,
                    'event_label' => $log->getEventLabel(),
                    'event_description' => $log->event_description,
                    'location' => $log->location,
                    'event_time' => $log->event_time?->toIso8601String(),
                    'source' => $log->source,
                ]),
                'print_logs' => $order->printLogs->map(fn($log) => [
                    'id' => $log->id,
                    'print_type' => $log->print_type,
                    'status' => $log->status,
                    'printer_name' => $log->printer_name,
                    'error_message' => $log->error_message,
                    'created_at' => $log->created_at->toIso8601String(),
                ]),
            ],
        ]);
    }

    /**
     * Bước 1: Xác nhận đơn hàng
     */
    public function confirm(Request $request, int $id): JsonResponse
    {
        $order = Order::where('tenant_id', $this->tenantContext->getTenant()->id)
            ->findOrFail($id);

        try {
            $updatedOrder = $this->workflowService->confirmOrder($order, auth()->id());

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $updatedOrder->id,
                    'status' => $updatedOrder->status,
                    'workflow_status' => $updatedOrder->workflow_status,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to confirm order',
            ], 400);
        }
    }

    /**
     * Bước 2: Bắt đầu chuẩn bị hàng
     */
    public function startPreparing(Request $request, int $id): JsonResponse
    {
        $order = Order::where('tenant_id', $this->tenantContext->getTenant()->id)
            ->findOrFail($id);

        try {
            $updatedOrder = $this->workflowService->startPreparing($order, auth()->id());

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $updatedOrder->id,
                    'status' => $updatedOrder->status,
                    'workflow_status' => $updatedOrder->workflow_status,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to start preparing order',
            ], 400);
        }
    }

    /**
     * Bước 3: Bấm chuẩn bị hàng -> Chờ in
     */
    public function readyToPrint(Request $request, int $id): JsonResponse
    {
        $order = Order::where('tenant_id', $this->tenantContext->getTenant()->id)
            ->findOrFail($id);

        try {
            $updatedOrder = $this->workflowService->markAsReadyToPrint($order, auth()->id());

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $updatedOrder->id,
                    'status' => $updatedOrder->status,
                    'workflow_status' => $updatedOrder->workflow_status,
                    'print_status' => $updatedOrder->print_status,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to mark order as ready to print',
            ], 400);
        }
    }

    /**
     * Bước 4: In đơn hàng
     */
    public function print(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'print_type' => 'required|string|in:waybill,invoice,label,picking_list',
            'printer_name' => 'nullable|string|max:100',
        ]);

        $order = Order::where('tenant_id', $this->tenantContext->getTenant()->id)
            ->findOrFail($id);

        try {
            $printLog = $this->workflowService->printOrder(
                $order,
                $request->input('print_type'),
                auth()->id(),
                $request->input('printer_name')
            );

            return response()->json([
                'success' => true,
                'data' => [
                    'print_log_id' => $printLog->id,
                    'status' => $printLog->status,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to print order',
            ], 400);
        }
    }

    /**
     * Bước 5: Giao hàng cho ĐVVC (quét đơn)
     */
    public function handOver(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'tracking_number' => 'nullable|string|max:100',
            'carrier' => 'nullable|string|max:100',
            'carrier_id' => 'nullable|string|max:100',
            'shipping_method' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
        ]);

        $order = Order::where('tenant_id', $this->tenantContext->getTenant()->id)
            ->findOrFail($id);

        try {
            $updatedOrder = $this->workflowService->handOverToCarrier(
                $order,
                $request->only(['tracking_number', 'carrier', 'carrier_id', 'shipping_method', 'notes']),
                auth()->id()
            );

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $updatedOrder->id,
                    'status' => $updatedOrder->status,
                    'workflow_status' => $updatedOrder->workflow_status,
                    'handed_over_at' => $updatedOrder->handed_over_at?->toIso8601String(),
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to hand over order to carrier',
            ], 400);
        }
    }

    /**
     * Bước 6: Xác nhận ĐVVC đã lấy hàng
     */
    public function confirmPickup(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'tracking_number' => 'nullable|string|max:100',
        ]);

        $order = Order::where('tenant_id', $this->tenantContext->getTenant()->id)
            ->findOrFail($id);

        try {
            $updatedOrder = $this->workflowService->confirmPickedUp(
                $order,
                $request->input('tracking_number'),
                auth()->id()
            );

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $updatedOrder->id,
                    'status' => $updatedOrder->status,
                    'workflow_status' => $updatedOrder->workflow_status,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to confirm pickup',
            ], 400);
        }
    }

    /**
     * Bước 7: Đang vận chuyển
     */
    public function inTransit(int $id): JsonResponse
    {
        $order = Order::where('tenant_id', $this->tenantContext->getTenant()->id)
            ->findOrFail($id);

        try {
            $updatedOrder = $this->workflowService->markAsInTransit($order, auth()->id());

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $updatedOrder->id,
                    'status' => $updatedOrder->status,
                    'workflow_status' => $updatedOrder->workflow_status,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to update order to in transit',
            ], 400);
        }
    }

    /**
     * Bước 8: Xác nhận đã giao hàng
     */
    public function delivered(int $id): JsonResponse
    {
        $order = Order::where('tenant_id', $this->tenantContext->getTenant()->id)
            ->findOrFail($id);

        try {
            $updatedOrder = $this->workflowService->markAsDelivered($order, auth()->id());

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $updatedOrder->id,
                    'status' => $updatedOrder->status,
                    'workflow_status' => $updatedOrder->workflow_status,
                    'delivered_at' => $updatedOrder->delivered_at?->toIso8601String(),
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to mark order as delivered',
            ], 400);
        }
    }

    /**
     * Bước 9: Giao hàng thất bại
     */
    public function deliveryFailed(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $order = Order::where('tenant_id', $this->tenantContext->getTenant()->id)
            ->findOrFail($id);

        try {
            $updatedOrder = $this->workflowService->markDeliveryFailed(
                $order,
                $request->input('reason'),
                auth()->id()
            );

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $updatedOrder->id,
                    'status' => $updatedOrder->status,
                    'workflow_status' => $updatedOrder->workflow_status,
                    'delivery_attempts' => $updatedOrder->delivery_attempts,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to mark order as delivery failed',
            ], 400);
        }
    }

    /**
     * Xử lý event từ ĐVVC (webhook)
     */
    public function carrierEvent(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'event_type' => 'required|string',
            'event_data' => 'nullable|array',
            'location' => 'nullable|string',
        ]);

        $order = Order::where('tenant_id', $this->tenantContext->getTenant()->id)
            ->findOrFail($id);

        try {
            $updatedOrder = $this->workflowService->handleCarrierEvent(
                $order,
                $request->input('event_type'),
                array_merge($request->input('event_data', []), ['location' => $request->input('location')])
            );

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $updatedOrder->id,
                    'status' => $updatedOrder->status,
                    'workflow_status' => $updatedOrder->workflow_status,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to process carrier event',
            ], 400);
        }
    }

    /**
     * Bulk action: Đánh dấu nhiều đơn sẵn sàng in
     */
    public function bulkReadyToPrint(Request $request): JsonResponse
    {
        $request->validate([
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'integer|exists:orders,id',
        ]);

        $orderIds = $request->input('order_ids');
        $tenantId = $this->tenantContext->getTenant()->id;

        $orders = Order::whereIn('id', $orderIds)
            ->where('tenant_id', $tenantId)
            ->whereIn('status', [Order::STATUS_CONFIRMED, Order::STATUS_PROCESSING])
            ->get();

        $success = 0;
        $errors = [];

        foreach ($orders as $order) {
            try {
                $this->workflowService->markAsReadyToPrint($order, auth()->id());
                $success++;
            } catch (\Exception $e) {
                $errors[] = [
                    'order_id' => $order->id,
                    'error' => 'Failed to update order status',
                ];
            }
        }

        return response()->json([
            'success' => true,
            'data' => [
                'success' => $success,
                'failed' => count($errors),
                'errors' => $errors,
            ],
        ]);
    }

    /**
     * Bulk action: In nhiều đơn
     */
    public function bulkPrint(Request $request): JsonResponse
    {
        $request->validate([
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'integer|exists:orders,id',
            'print_type' => 'required|string|in:waybill,invoice,label,picking_list',
            'printer_name' => 'nullable|string|max:100',
        ]);

        $orderIds = $request->input('order_ids');
        $tenantId = $this->tenantContext->getTenant()->id;

        $orders = Order::whereIn('id', $orderIds)
            ->where('tenant_id', $tenantId)
            ->whereIn('status', [Order::STATUS_AWAITING_PRINT, Order::STATUS_READY_TO_SHIP, Order::STATUS_PICKING_UP])
            ->get();

        $success = 0;
        $failed = 0;
        $errors = [];

        foreach ($orders as $order) {
            try {
                $this->workflowService->printOrder(
                    $order,
                    $request->input('print_type'),
                    auth()->id(),
                    $request->input('printer_name')
                );
                $success++;
            } catch (\Exception $e) {
                $failed++;
                $errors[] = [
                    'order_id' => $order->id,
                    'error' => 'Failed to print order',
                ];
            }
        }

        return response()->json([
            'success' => true,
            'data' => [
                'success' => $success,
                'failed' => $failed,
                'errors' => $errors,
            ],
        ]);
    }
}
