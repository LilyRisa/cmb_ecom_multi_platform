<?php

namespace App\Services\Order;

use App\Events\OrderCreated;
use App\Events\OrderStatusChanged;
use App\Models\Fulfillment;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Tenant;
use App\Services\Inventory\InventoryService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

class OrderService
{
    public function __construct(
        private InventoryService $inventoryService,
        private DuplicateOrderDetectionService $duplicateDetectionService
    ) {}

    /**
     * Check for duplicate orders before creating
     * Returns detection result or null if no duplicates
     */
    public function checkDuplicate(Tenant $tenant, array $data): ?array
    {
        $detectionResult = $this->duplicateDetectionService->detect($tenant, $data);

        if ($detectionResult['is_duplicate']) {
            return $detectionResult;
        }

        return null;
    }

    public function list(Tenant $tenant, array $filters = [], int $perPage = 15, int $page = 1): LengthAwarePaginator
    {
        $query = Order::query()
            ->where('tenant_id', $tenant->id)
            ->with(['store', 'items', 'fulfillment']);

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['source'])) {
            $query->where('source', $filters['source']);
        }

        if (!empty($filters['store_id'])) {
            $query->where('store_id', $filters['store_id']);
        }

        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_email', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%")
                    ->orWhere('external_order_id', 'like', "%{$search}%");
            });
        }

        if (!empty($filters['date_from'])) {
            $query->whereDate('order_date', '>=', $filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $query->whereDate('order_date', '<=', $filters['date_to']);
        }

        if (!empty($filters['min_amount'])) {
            $query->where('total_amount', '>=', $filters['min_amount']);
        }

        if (!empty($filters['max_amount'])) {
            $query->where('total_amount', '<=', $filters['max_amount']);
        }

        return $query->orderBy('created_at', 'desc')->paginate($perPage, ['*'], 'page', $page);
    }

    public function create(Tenant $tenant, array $data): Order
    {
        return DB::transaction(function () use ($tenant, $data) {
            $orderNumber = $this->generateOrderNumber($tenant);

            $order = Order::create([
                'tenant_id' => $tenant->id,
                'store_id' => $data['store_id'] ?? null,
                'order_number' => $orderNumber,
                'store_order_id' => $data['store_order_id'] ?? null,
                'status' => Order::STATUS_PENDING,
                'source' => $data['source'] ?? Order::SOURCE_MANUAL,
                'customer_name' => $data['customer_name'],
                'customer_email' => $data['customer_email'] ?? null,
                'customer_phone' => $data['customer_phone'] ?? null,
                'shipping_address' => $data['shipping_address'] ?? null,
                'billing_address' => $data['billing_address'] ?? null,
                'customer_notes' => $data['customer_notes'] ?? null,
                'internal_notes' => $data['internal_notes'] ?? null,
                'order_date' => $data['order_date'] ?? now(),
            ]);

            if (!empty($data['items'])) {
                $this->addItems($order, $data['items']);
            }

            $this->calculateTotals($order, $data);

            $this->recordStatusHistory($order, null, Order::STATUS_PENDING, 'Order created');

            Event::dispatch(new OrderCreated($order));

            return $order->load(['items', 'store', 'fulfillment']);
        });
    }

    public function update(Order $order, array $data): Order
    {
        return DB::transaction(function () use ($order, $data) {
            $orderableData = array_filter([
                'customer_name' => $data['customer_name'] ?? null,
                'customer_email' => $data['customer_email'] ?? null,
                'customer_phone' => $data['customer_phone'] ?? null,
                'shipping_address' => $data['shipping_address'] ?? null,
                'billing_address' => $data['billing_address'] ?? null,
                'customer_notes' => $data['customer_notes'] ?? null,
                'internal_notes' => $data['internal_notes'] ?? null,
            ], fn($v) => $v !== null);

            if (!empty($orderableData)) {
                $order->update($orderableData);
            }

            if (isset($data['items'])) {
                $order->items()->delete();
                $this->addItems($order, $data['items']);
                $this->calculateTotals($order, $data);
            }

            return $order->fresh(['items', 'store', 'fulfillment']);
        });
    }

    public function addItems(Order $order, array $items): void
    {
        foreach ($items as $item) {
            $variant = isset($item['variant_id']) 
                ? \App\Models\ProductVariant::with('product')->find($item['variant_id']) 
                : null;

            $unitPrice = $item['unit_price'] ?? ($variant?->price ?? 0);
            $quantity = $item['quantity'] ?? 1;
            $discountAmount = $item['discount_amount'] ?? 0;
            $totalAmount = ($unitPrice * $quantity) - $discountAmount;

            OrderItem::create([
                'order_id' => $order->id,
                'variant_id' => $item['variant_id'] ?? null,
                'product_name' => $item['product_name'] ?? ($variant?->product?->name ?? 'Unknown Product'),
                'variant_name' => $item['variant_name'] ?? ($variant?->name ?? null),
                'sku' => $item['sku'] ?? ($variant?->sku ?? null),
                'unit_price' => $unitPrice,
                'quantity' => $quantity,
                'discount_amount' => $discountAmount,
                'total_amount' => $totalAmount,
            ]);
        }
    }

    public function calculateTotals(Order $order, array $data = []): Order
    {
        $items = $order->items;
        
        $subtotal = $items->sum(function ($item) {
            return ($item->unit_price * $item->quantity) - $item->discount_amount;
        });

        $discountAmount = $data['discount_amount'] ?? $order->discount_amount ?? 0;
        $shippingAmount = $data['shipping_amount'] ?? $order->shipping_amount ?? 0;
        $taxAmount = $data['tax_amount'] ?? $order->tax_amount ?? 0;

        $totalAmount = $subtotal - $discountAmount + $shippingAmount + $taxAmount;

        $order->update([
            'subtotal' => $subtotal,
            'discount_amount' => $discountAmount,
            'shipping_amount' => $shippingAmount,
            'tax_amount' => $taxAmount,
            'total_amount' => max(0, $totalAmount),
        ]);

        return $order;
    }

    public function processOrder(Order $order, int $userId = null): Order
    {
        if ($order->status !== Order::STATUS_PENDING) {
            throw new \Exception("Order must be in pending status to process. Current status: {$order->status}");
        }

        return DB::transaction(function () use ($order, $userId) {
            $this->validateStock($order);
            $this->allocateStock($order);
            
            $this->updateStatus($order, Order::STATUS_PROCESSING, 'Order processing started', $userId);

            return $order->fresh(['items', 'store', 'fulfillment']);
        });
    }

    public function validateStock(Order $order): array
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

    public function allocateStock(Order $order): void
    {
        foreach ($order->items as $item) {
            if (!$item->variant_id) {
                continue;
            }

            $this->inventoryService->allocateForOrder(
                $item->variant_id,
                $item->quantity,
                $order->id,
                $order->tenant->default_warehouse_id
            );
        }
    }

    public function releaseStock(Order $order): void
    {
        foreach ($order->items as $item) {
            if (!$item->variant_id) {
                continue;
            }

            $this->inventoryService->releaseFromOrder(
                $item->variant_id,
                $item->quantity,
                $order->id,
                $order->tenant->default_warehouse_id
            );
        }
    }

    public function updateStatus(Order $order, string $newStatus, ?string $notes = null, ?int $userId = null): Order
    {
        if (!$order->canChangeStatus($newStatus)) {
            throw new \Exception("Cannot change status from '{$order->status}' to '{$newStatus}'");
        }

        $oldStatus = $order->status;

        return DB::transaction(function () use ($order, $oldStatus, $newStatus, $notes, $userId) {
            $order->update(['status' => $newStatus]);

            if ($newStatus === Order::STATUS_SHIPPED && !$order->shipped_at) {
                $order->update(['shipped_at' => now()]);
            }

            if ($newStatus === Order::STATUS_DELIVERED && !$order->delivered_at) {
                $order->update(['delivered_at' => now()]);
            }

            if ($newStatus === Order::STATUS_CANCELLED) {
                $this->releaseStock($order);
            }

            $this->recordStatusHistory($order, $oldStatus, $newStatus, $notes, $userId);

            Event::dispatch(new OrderStatusChanged($order, $oldStatus, $newStatus));

            return $order->fresh(['items', 'store', 'fulfillment', 'statusHistory']);
        });
    }

    public function cancel(Order $order, string $reason, ?int $userId = null): Order
    {
        if ($order->isCancelled()) {
            throw new \Exception('Order is already cancelled');
        }

        return $this->updateStatus($order, Order::STATUS_CANCELLED, $reason, $userId);
    }

    public function addFulfillment(Order $order, array $data): Fulfillment
    {
        if ($order->fulfillment) {
            $order->fulfillment->update([
                'tracking_number' => $data['tracking_number'] ?? $order->fulfillment->tracking_number,
                'carrier' => $data['carrier'] ?? $order->fulfillment->carrier,
                'shipping_method' => $data['shipping_method'] ?? $order->fulfillment->shipping_method,
                'label_url' => $data['label_url'] ?? $order->fulfillment->label_url,
                'tracking_url' => $data['tracking_url'] ?? $order->fulfillment->tracking_url,
            ]);

            if (!$order->fulfillment->shipped_at && !empty($data['shipped_at'])) {
                $order->fulfillment->update(['shipped_at' => $data['shipped_at']]);
                $this->updateStatus($order, Order::STATUS_SHIPPED, 'Order shipped', $data['changed_by'] ?? null);
            }

            return $order->fulfillment;
        }

        $fulfillment = Fulfillment::create([
            'order_id' => $order->id,
            'tracking_number' => $data['tracking_number'] ?? null,
            'carrier' => $data['carrier'] ?? null,
            'shipping_method' => $data['shipping_method'] ?? null,
            'label_url' => $data['label_url'] ?? null,
            'tracking_url' => $data['tracking_url'] ?? null,
            'shipped_at' => $data['shipped_at'] ?? null,
        ]);

        if ($fulfillment->shipped_at) {
            $this->updateStatus($order, Order::STATUS_SHIPPED, 'Order shipped', $data['changed_by'] ?? null);
        }

        return $fulfillment;
    }

    public function recordStatusHistory(Order $order, ?string $fromStatus, string $toStatus, ?string $notes = null, ?int $userId = null): OrderStatusHistory
    {
        return OrderStatusHistory::create([
            'order_id' => $order->id,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'notes' => $notes,
            'changed_by' => $userId,
        ]);
    }

    public function getTimeline(Order $order): \Illuminate\Database\Eloquent\Collection
    {
        return $order->statusHistory()->with('changedBy')->get();
    }

    public function generateOrderNumber(Tenant $tenant): string
    {
        $year = date('y');

        $lastOrder = Order::where('tenant_id', $tenant->id)
            ->whereYear('created_at', now()->year)
            ->orderBy('order_number', 'desc')
            ->first();

        $sequence = 1;
        if ($lastOrder) {
            $sequence = (int) substr($lastOrder->order_number, 2) + 1;
        }

        return $year . str_pad($sequence, 6, '0', STR_PAD_LEFT);
    }

    public function markAsPaid(Order $order): Order
    {
        $order->update(['paid_at' => now()]);
        return $order;
    }

    public function getStats(Tenant $tenant, ?string $startDate = null, ?string $endDate = null): array
    {
        $query = Order::where('tenant_id', $tenant->id);

        if ($startDate) {
            $query->whereDate('order_date', '>=', $startDate);
        }

        if ($endDate) {
            $query->whereDate('order_date', '<=', $endDate);
        }

        $totalOrders = $query->count();
        $totalRevenue = $query->sum('total_amount');

        return [
            'total' => $totalOrders,
            'total_revenue' => $totalRevenue,
            'pending' => (clone $query)->where('status', Order::STATUS_PENDING)->count(),
            'confirmed' => (clone $query)->where('status', Order::STATUS_CONFIRMED)->count(),
            'processing' => (clone $query)->where('status', Order::STATUS_PROCESSING)->count(),
            'shipped' => (clone $query)->where('status', Order::STATUS_SHIPPED)->count(),
            'delivered' => (clone $query)->where('status', Order::STATUS_DELIVERED)->count(),
            'cancelled' => (clone $query)->where('status', Order::STATUS_CANCELLED)->count(),
            'on_hold' => (clone $query)->where('status', Order::STATUS_ON_HOLD)->count(),
            'partially_shipped' => (clone $query)->where('status', Order::STATUS_PARTIALLY_SHIPPED)->count(),
        ];
    }
}
