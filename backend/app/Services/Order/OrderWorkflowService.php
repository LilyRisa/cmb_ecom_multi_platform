<?php

namespace App\Services\Order;

use App\Models\Fulfillment;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderDeliveryLog;
use App\Models\OrderItem;
use App\Models\OrderPrintLog;
use App\Models\OrderStatusHistory;
use App\Models\Tenant;
use App\Services\Inventory\InventoryService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

class OrderWorkflowService
{
    /**
     * Cập nhật workflow status của đơn hàng
     */
    public function updateWorkflowStatus(
        Order $order,
        string $workflowStatus,
        ?string $notes = null,
        ?int $userId = null
    ): Order {
        return DB::transaction(function () use ($order, $workflowStatus, $notes, $userId) {
            $oldWorkflowStatus = $order->workflow_status;

            $order->update(['workflow_status' => $workflowStatus]);

            // Ghi log trạng thái
            $this->recordWorkflowHistory($order, $oldWorkflowStatus, $workflowStatus, $notes, $userId);

            return $order->fresh(['items', 'store', 'fulfillment', 'statusHistory']);
        });
    }

    /**
     * Bước 1: Xác nhận đơn hàng (từ pending -> confirmed)
     */
    public function confirmOrder(Order $order, ?int $userId = null): Order
    {
        if ($order->status !== Order::STATUS_PENDING) {
            throw new \Exception("Order must be in pending status to confirm. Current status: {$order->status}");
        }

        return DB::transaction(function () use ($order, $userId) {
            $order->update([
                'status' => Order::STATUS_CONFIRMED,
                'workflow_status' => self::WORKFLOW_CONFIRMED,
            ]);

            $this->recordWorkflowHistory($order, Order::STATUS_PENDING, Order::STATUS_CONFIRMED, 'Order confirmed', $userId);

            Event::dispatch(new \App\Events\OrderStatusChanged($order, Order::STATUS_PENDING, Order::STATUS_CONFIRMED));

            return $order->fresh(['items', 'store', 'fulfillment']);
        });
    }

    /**
     * Bước 2: Bắt đầu chuẩn bị hàng (confirmed -> processing)
     */
    public function startPreparing(Order $order, ?int $userId = null): Order
    {
        if ($order->status !== Order::STATUS_CONFIRMED) {
            throw new \Exception("Order must be confirmed to start preparing. Current status: {$order->status}");
        }

        return DB::transaction(function () use ($order, $userId) {
            // Validate stock
            $errors = $this->validateStock($order);
            if (!empty($errors)) {
                throw new \Exception("Insufficient stock for items: " . json_encode($errors));
            }

            // Allocate stock
            $this->allocateStock($order);

            $order->update([
                'status' => Order::STATUS_PROCESSING,
                'workflow_status' => self::WORKFLOW_PREPARING,
            ]);

            $this->recordWorkflowHistory($order, Order::STATUS_CONFIRMED, Order::STATUS_PROCESSING, 'Started preparing order', $userId);

            return $order->fresh(['items', 'store', 'fulfillment']);
        });
    }

    /**
     * Bước 3: Bấm chuẩn bị hàng -> Chuyển sang chờ in
     * (processing -> awaiting_print)
     * Gửi thông tin lên TikTok Shop / Shopee khi bấm nút này
     */
    public function markAsReadyToPrint(Order $order, ?int $userId = null): Order
    {
        if (!in_array($order->status, [Order::STATUS_CONFIRMED, Order::STATUS_PROCESSING])) {
            throw new \Exception("Order must be confirmed or processing to mark as ready to print. Current status: {$order->status}");
        }

        return DB::transaction(function () use ($order, $userId) {
            $order->update([
                'status' => Order::STATUS_AWAITING_PRINT,
                'workflow_status' => self::WORKFLOW_AWAITING_PRINT,
                'print_status' => Order::PRINT_PENDING,
            ]);

            $this->recordWorkflowHistory($order, $order->getOriginal('status') ?? Order::STATUS_PROCESSING, Order::STATUS_AWAITING_PRINT, 'Marked as ready to print', $userId);

            // TODO: Gửi thông tin lên TikTok Shop / Shopee tại đây
            // $this->notifyPlatform($order, 'ready_to_ship');

            return $order->fresh(['items', 'store', 'fulfillment']);
        });
    }

    /**
     * Bước 4: In đơn hàng
     */
    public function printOrder(Order $order, string $printType, ?int $userId = null, ?string $printerName = null): OrderPrintLog
    {
        if (!$order->canPrint()) {
            throw new \Exception("Order cannot be printed in current status: {$order->status}");
        }

        return DB::transaction(function () use ($order, $printType, $userId, $printerName) {
            $printLog = OrderPrintLog::create([
                'order_id' => $order->id,
                'print_type' => $printType,
                'status' => OrderPrintLog::STATUS_PENDING,
                'printer_name' => $printerName,
                'printed_by' => $userId,
            ]);

            try {
                // TODO: Gọi service in thực tế tại đây
                // $this->actualPrint($order, $printType);

                $printLog->markAsSuccess($printerName);

                // Update order print status
                $order->update([
                    'print_status' => Order::PRINT_PRINTED,
                    'printed_at' => now(),
                    'printed_by' => $userId,
                    'workflow_status' => self::WORKFLOW_PRINTED,
                ]);

                // Nếu đang ở trạng thái awaiting_print, chuyển sang ready_to_ship
                if ($order->status === Order::STATUS_AWAITING_PRINT) {
                    $order->update(['status' => Order::STATUS_READY_TO_SHIP]);
                }

            } catch (\Exception $e) {
                $printLog->markAsFailed($e->getMessage());
                $order->update(['print_status' => Order::PRINT_FAILED]);
                throw $e;
            }

            return $printLog;
        });
    }

    /**
     * Bước 5: Giao hàng cho ĐVVC (ready_to_ship -> picking_up)
     * Thao tác này sẽ dùng điện thoại quét để xác nhận gói hàng đầy đủ
     */
    public function handOverToCarrier(
        Order $order,
        array $handoverData,
        ?int $userId = null
    ): Order {
        if (!in_array($order->status, [Order::STATUS_READY_TO_SHIP, Order::STATUS_PICKING_UP])) {
            throw new \Exception("Order must be ready to ship to hand over. Current status: {$order->status}");
        }

        return DB::transaction(function () use ($order, $handoverData, $userId) {
            // Tạo fulfillment nếu chưa có
            if (!$order->fulfillment) {
                Fulfillment::create([
                    'order_id' => $order->id,
                    'tracking_number' => $handoverData['tracking_number'] ?? null,
                    'carrier' => $handoverData['carrier'] ?? null,
                    'carrier_id' => $handoverData['carrier_id'] ?? null,
                    'shipping_method' => $handoverData['shipping_method'] ?? null,
                ]);
            }

            $order->update([
                'status' => Order::STATUS_PICKING_UP,
                'workflow_status' => self::WORKFLOW_PICKING_UP,
                'handed_over_at' => now(),
                'handed_over_by' => $userId,
            ]);

            // Ghi delivery log
            OrderDeliveryLog::createInternalEvent(
                $order,
                OrderDeliveryLog::EVENT_PICKED_UP,
                $handoverData['notes'] ?? 'Đã bàn giao cho đơn vị vận chuyển',
                $userId
            );

            $this->recordWorkflowHistory($order, Order::STATUS_READY_TO_SHIP, Order::STATUS_PICKING_UP, 'Handed over to carrier', $userId);

            // TODO: Gửi thông báo cho khách hàng

            return $order->fresh(['items', 'store', 'fulfillment']);
        });
    }

    /**
     * Bước 6: ĐVVC xác nhận đã lấy hàng (picking_up -> shipped)
     * Được gọi từ API webhook của ĐVVC hoặc thao tác nội bộ
     */
    public function confirmPickedUp(Order $order, ?string $trackingNumber = null, ?int $userId = null): Order
    {
        if ($order->status !== Order::STATUS_PICKING_UP) {
            throw new \Exception("Order must be in picking up status. Current status: {$order->status}");
        }

        return DB::transaction(function () use ($order, $trackingNumber, $userId) {
            $updateData = [
                'status' => Order::STATUS_SHIPPED,
                'workflow_status' => self::WORKFLOW_PICKED_UP,
                'carrier_confirmed_at' => now(),
                'shipped_at' => now(),
            ];

            if ($trackingNumber && $order->fulfillment) {
                $order->fulfillment->update(['tracking_number' => $trackingNumber]);
            }

            $order->update($updateData);

            OrderDeliveryLog::createInternalEvent(
                $order,
                OrderDeliveryLog::EVENT_PICKED_UP,
                'Đơn vị vận chuyển đã xác nhận lấy hàng',
                $userId
            );

            $this->recordWorkflowHistory($order, Order::STATUS_PICKING_UP, Order::STATUS_SHIPPED, 'Carrier confirmed pickup', $userId);

            Event::dispatch(new \App\Events\OrderStatusChanged($order, Order::STATUS_PICKING_UP, Order::STATUS_SHIPPED));

            return $order->fresh(['items', 'store', 'fulfillment']);
        });
    }

    /**
     * Bước 7: Cập nhật trạng thái đang vận chuyển
     */
    public function markAsInTransit(Order $order, ?int $userId = null): Order
    {
        if ($order->status !== Order::STATUS_SHIPPED) {
            throw new \Exception("Order must be shipped to mark as in transit. Current status: {$order->status}");
        }

        return DB::transaction(function () use ($order, $userId) {
            $order->update([
                'status' => Order::STATUS_IN_TRANSIT,
                'workflow_status' => self::WORKFLOW_IN_TRANSIT,
            ]);

            OrderDeliveryLog::createInternalEvent(
                $order,
                OrderDeliveryLog::EVENT_IN_TRANSIT,
                'Đơn hàng đang được vận chuyển',
                $userId
            );

            $this->recordWorkflowHistory($order, Order::STATUS_SHIPPED, Order::STATUS_IN_TRANSIT, 'In transit', $userId);

            return $order->fresh(['items', 'store', 'fulfillment']);
        });
    }

    /**
     * Bước 8: Xác nhận đã giao hàng thành công
     */
    public function markAsDelivered(Order $order, ?int $userId = null): Order
    {
        if (!in_array($order->status, [Order::STATUS_IN_TRANSIT, Order::STATUS_SHIPPED])) {
            throw new \Exception("Order must be shipped or in transit to mark as delivered. Current status: {$order->status}");
        }

        return DB::transaction(function () use ($order, $userId) {
            $order->update([
                'status' => Order::STATUS_DELIVERED,
                'workflow_status' => self::WORKFLOW_DELIVERED,
                'delivered_at' => now(),
            ]);

            OrderDeliveryLog::createInternalEvent(
                $order,
                OrderDeliveryLog::EVENT_DELIVERED,
                'Đã giao hàng thành công',
                $userId
            );

            $this->recordWorkflowHistory($order, $order->getOriginal('status') ?? Order::STATUS_IN_TRANSIT, Order::STATUS_DELIVERED, 'Delivered', $userId);

            Event::dispatch(new \App\Events\OrderStatusChanged($order, Order::STATUS_IN_TRANSIT, Order::STATUS_DELIVERED));

            return $order->fresh(['items', 'store', 'fulfillment']);
        });
    }

    /**
     * Bước 9: Giao hàng thất bại
     */
    public function markDeliveryFailed(Order $order, string $reason, ?int $userId = null): Order
    {
        if ($order->status !== Order::STATUS_IN_TRANSIT) {
            throw new \Exception("Order must be in transit to mark as failed delivery. Current status: {$order->status}");
        }

        return DB::transaction(function () use ($order, $reason, $userId) {
            $order->update([
                'status' => Order::STATUS_FAILED_DELIVERY,
                'workflow_status' => self::WORKFLOW_FAILED,
                'delivery_attempts' => $order->delivery_attempts + 1,
            ]);

            OrderDeliveryLog::createInternalEvent(
                $order,
                OrderDeliveryLog::EVENT_FAILED_DELIVERY,
                "Giao hàng thất bại: {$reason}",
                $userId
            );

            $this->recordWorkflowHistory($order, Order::STATUS_IN_TRANSIT, Order::STATUS_FAILED_DELIVERY, "Delivery failed: {$reason}", $userId);

            return $order->fresh(['items', 'store', 'fulfillment']);
        });
    }

    /**
     * Xử lý event từ ĐVVC (webhook)
     */
    public function handleCarrierEvent(Order $order, string $eventType, array $eventData = []): Order
    {
        return DB::transaction(function () use ($order, $eventType, $eventData) {
            // Tạo delivery log
            OrderDeliveryLog::createFromCarrierEvent(
                $order,
                $eventType,
                $eventData,
                $eventData['location'] ?? null
            );

            // Cập nhật trạng thái dựa trên event
            switch ($eventType) {
                case OrderDeliveryLog::EVENT_PICKED_UP:
                    return $this->confirmPickedUp($order, $eventData['tracking_number'] ?? null);

                case OrderDeliveryLog::EVENT_IN_TRANSIT:
                    if ($order->status === Order::STATUS_SHIPPED) {
                        return $this->markAsInTransit($order);
                    }
                    break;

                case OrderDeliveryLog::EVENT_OUT_FOR_DELIVERY:
                    // Có thể thêm trạng thái riêng nếu cần
                    break;

                case OrderDeliveryLog::EVENT_DELIVERED:
                    return $this->markAsDelivered($order);

                case OrderDeliveryLog::EVENT_FAILED_DELIVERY:
                    return $this->markDeliveryFailed($order, $eventData['reason'] ?? 'Unknown');
            }

            return $order;
        });
    }

    /**
     * Validate stock availability
     */
    protected function validateStock(Order $order): array
    {
        $errors = [];

        foreach ($order->items as $item) {
            if (!$item->variant_id) {
                continue;
            }

            $inventory = Inventory::where('variant_id', $item->variant_id)
                ->where('warehouse_id', $order->tenant->default_warehouse_id)
                ->first();

            if (!$inventory || $inventory->quantity < $item->quantity) {
                $errors[] = [
                    'item_id' => $item->id,
                    'variant_id' => $item->variant_id,
                    'product_name' => $item->product_name,
                    'requested' => $item->quantity,
                    'available' => $inventory?->quantity ?? 0,
                ];
            }
        }

        return $errors;
    }

    /**
     * Allocate stock for order
     */
    protected function allocateStock(Order $order): void
    {
        $inventoryService = app(InventoryService::class);

        foreach ($order->items as $item) {
            if (!$item->variant_id) {
                continue;
            }

            $inventoryService->allocateForOrder(
                $item->variant_id,
                $item->quantity,
                $order->id,
                $order->tenant->default_warehouse_id
            );
        }
    }

    /**
     * Record workflow history
     */
    protected function recordWorkflowHistory(
        Order $order,
        ?string $fromStatus,
        string $toStatus,
        ?string $notes = null,
        ?int $userId = null
    ): OrderStatusHistory {
        return OrderStatusHistory::create([
            'order_id' => $order->id,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'notes' => $notes,
            'changed_by' => $userId,
        ]);
    }
}
