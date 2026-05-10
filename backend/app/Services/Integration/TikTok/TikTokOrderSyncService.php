<?php

namespace App\Services\Integration\TikTok;

use App\Models\Store;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\StoreConnection;
use App\Models\Fulfillment;
use App\Models\OrderStatusHistory;
use App\Services\Integration\TikTok\TikTokStoreAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Carbon\Carbon;

class TikTokOrderSyncService
{
    private TikTokStoreAdapter $adapter;
    private int $batchSize;

    public const TIKTOK_STATUS_UNPAID = 'UNPAID';
    public const TIKTOK_STATUS_ON_HOLD = 'ON_HOLD';
    public const TIKTOK_STATUS_AWAITING_SHIPMENT = 'AWAITING_SHIPMENT';
    public const TIKTOK_STATUS_PARTIALLY_SHIPPING = 'PARTIALLY_SHIPPING';
    public const TIKTOK_STATUS_AWAITING_COLLECTION = 'AWAITING_COLLECTION';
    public const TIKTOK_STATUS_IN_TRANSIT = 'IN_TRANSIT';
    public const TIKTOK_STATUS_DELIVERED = 'DELIVERED';
    public const TIKTOK_STATUS_COMPLETED = 'COMPLETED';
    public const TIKTOK_STATUS_CANCELLED = 'CANCELLED';

    public function __construct(?TikTokStoreAdapter $adapter = null)
    {
        $this->adapter = $adapter ?? new TikTokStoreAdapter();
        $this->batchSize = config('tiktok.sync.order_batch_size', 50);
    }

    public function setStore(Store $store): self
    {
        $this->adapter->setStore($store);
        return $this;
    }

    public function getAdapter(): TikTokStoreAdapter
    {
        return $this->adapter;
    }

    public function syncOrders(?Carbon $since = null): array
    {
        if (!$this->adapter->isConnected()) {
            return [
                'success' => false,
                'error' => 'Store not connected to TikTok',
                'synced' => 0,
                'created' => 0,
                'updated' => 0,
            ];
        }

        if ($this->adapter->needsTokenRefresh()) {
            $this->adapter->refreshToken();
        }

        $results = [
            'success' => true,
            'synced' => 0,
            'created' => 0,
            'updated' => 0,
            'errors' => [],
        ];

        try {
            $since = $since ?? $this->getLastSyncTime();
            $orders = $this->fetchOrders($since);

            foreach ($orders as $orderData) {
                try {
                    $result = $this->syncOrder($orderData);
                    if ($result['created']) {
                        $results['created']++;
                    } elseif ($result['updated']) {
                        $results['updated']++;
                    }
                    $results['synced']++;
                } catch (\Exception $e) {
                    $results['errors'][] = [
                        'order_id' => $orderData['id'] ?? 'unknown',
                        'error' => $e->getMessage(),
                    ];
                    Log::error('TikTok order sync error', [
                        'order_id' => $orderData['id'] ?? 'unknown',
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $this->updateLastSyncTime();
        } catch (\Exception $e) {
            $results['success'] = false;
            $results['error'] = $e->getMessage();
            Log::error('TikTok order sync failed', [
                'store_id' => $this->adapter->getConnection()?->store_id,
                'error' => $e->getMessage(),
            ]);
        }

        return $results;
    }

    protected function fetchOrders(Carbon $since): array
    {
        $allOrders = [];
        $pageToken = null;

        do {
            $query = [
                'page_size' => $this->batchSize,
                'sort_field' => 'create_time',
                'sort_order' => 'DESC',
            ];

            if ($since) {
                $filters = [
                    'create_time_ge' => $since->timestamp,
                    'create_time_lt' => now()->timestamp,
                ];
            } else {
                $filters = [];
            }

            if ($pageToken) {
                $query['page_token'] = $pageToken;
            }

            $response = $this->adapter->getApiClient()->getOrders(array_merge($query, $filters));

            $orders = $response['orders'] ?? [];
            $allOrders = array_merge($allOrders, $orders);

            $pageToken = $response['next_page_token'] ?? null;

        } while ($pageToken && count($allOrders) < 1000);

        return $allOrders;
    }

    protected function syncOrder(array $orderData): array
    {
        $orderId = $this->getValue($orderData, 'id');
        if (!$orderId) {
            throw new \Exception('Order ID is required');
        }

        $existingOrder = Order::where('external_order_id', $orderId)
            ->where('store_id', $this->adapter->getConnection()?->store_id)
            ->first();

        return DB::transaction(function () use ($orderData, $existingOrder) {
            if ($existingOrder) {
                return $this->updateOrder($existingOrder, $orderData);
            } else {
                return $this->createOrder($orderData);
            }
        });
    }

    protected function createOrder(array $data): array
    {
        $store = Store::find($this->adapter->getConnection()?->store_id);
        if (!$store) {
            throw new \Exception('Store not found');
        }

        $recipient = $this->valueAsArray($data, 'recipient_address');
        $payment = $this->valueAsArray($data, 'payment');

        $order = Order::create([
            'tenant_id' => $store->tenant_id,
            'store_id' => $store->id,
            'external_order_id' => $orderId = $this->getValue($data, 'id'),
            'external_platform' => 'tiktok',
            'order_number' => $this->generateOrderNumber($store->tenant_id),
            'store_order_id' => $this->getValue($data, 'order_id', $orderId),

            // Customer info
            'customer_name' => $this->getValue($recipient, 'recipient_name', $this->getValue($data, 'buyer_nickname')),
            'customer_email' => $this->getValue($data, 'buyer_email'),
            'customer_phone' => $this->getValue($recipient, 'phone'),

            // Address
            'shipping_address' => [
                'recipient_name' => $this->getValue($recipient, 'recipient_name'),
                'phone' => $this->getValue($recipient, 'phone'),
                'address1' => $this->getValue($recipient, 'address1'),
                'address2' => $this->getValue($recipient, 'address2'),
                'city' => $this->getValue($recipient, 'city'),
                'state' => $this->getValue($recipient, 'state'),
                'district' => $this->getValue($recipient, 'district'),
                'zip_code' => $this->getValue($recipient, 'zip_code'),
                'country' => $this->getValue($recipient, 'country'),
                'full_address' => $this->getValue($recipient, 'full_address'),
            ],

            // Status & Payment
            'status' => $this->mapOrderStatus($this->getValue($data, 'status', self::TIKTOK_STATUS_UNPAID)),
            'source' => 'tiktok',

            // Financials
            'currency' => $this->getValue($payment, 'currency', 'VND'),
            'subtotal' => $this->amountFromMinor($this->getValue($payment, 'original_total_product_price', $this->getValue($payment, 'total_amount'))),
            'discount_amount' => $this->amountFromMinor($this->getValue($payment, 'seller_discount', 0) + $this->getValue($payment, 'platform_discount', 0)),
            'shipping_amount' => $this->amountFromMinor($this->getValue($payment, 'shipping_fee', 0)),
            'tax_amount' => $this->amountFromMinor($this->getValue($payment, 'tax', 0)),
            'total_amount' => $this->amountFromMinor($this->getValue($payment, 'total_amount', 0)),

            // Notes
            'customer_notes' => $this->getValue($data, 'buyer_message'),
            'seller_note' => $this->getValue($data, 'seller_note'),

            // Dates
            'order_date' => $this->timestampFrom($this->getValue($data, 'create_time')) ?? now(),
            'paid_at' => $this->timestampFrom($this->getValue($data, 'paid_time')),
            'shipped_at' => $this->timestampFrom($this->getValue($data, 'rts_time')),
            'delivered_at' => $this->timestampFrom($this->getValue($data, 'delivery_time')),

            // Extra TikTok fields
            'tiktok_data' => [
                'user_id' => $this->getValue($data, 'user_id'),
                'buyer_nickname' => $this->getValue($data, 'buyer_nickname'),
                'buyer_avatar' => $this->getValue($data, 'buyer_avatar'),
                'is_cod' => (bool) $this->getValue($data, 'is_cod', false),
                'is_exchange_order' => (bool) $this->getValue($data, 'is_exchange_order', false),
                'is_replacement_order' => (bool) $this->getValue($data, 'is_replacement_order', false),
                'is_subscription_order' => (bool) $this->getValue($data, 'is_subscription_order', false),
                'is_sample_order' => (bool) $this->getValue($data, 'is_sample_order', false),
                'is_buyer_request_cancel' => (bool) $this->getValue($data, 'is_buyer_request_cancel', false),
                'fulfillment_type' => $this->getValue($data, 'fulfillment_type'),
                'shipping_type' => $this->getValue($data, 'shipping_type'),
                'shipping_provider' => $this->getValue($data, 'shipping_provider'),
                'tracking_number' => $this->getValue($data, 'tracking_number'),
                'delivery_option_id' => $this->getValue($data, 'delivery_option_id'),
                'delivery_option_name' => $this->getValue($data, 'delivery_option_name'),
                'order_type' => $this->getValue($data, 'order_type'),
                'cancel_reason' => $this->getValue($data, 'cancel_reason'),
                'cancellation_initiator' => $this->getValue($data, 'cancellation_initiator'),
                'cancel_time' => $this->getValue($data, 'cancel_time'),
                'pickup_id' => $this->getValue($data, 'pickup_id'),
                'awb_number' => $this->getValue($data, 'awb_number'),
                'split_or_combine_tag' => $this->getValue($data, 'split_or_combine_tag'),
                'auto_combine_group_id' => $this->getValue($data, 'auto_combine_group_id'),
                'has_updated_recipient_address' => (bool) $this->getValue($data, 'has_updated_recipient_address', false),
                'platform_order_id' => $this->getValue($data, 'order_id'),
            ],
        ]);

        $this->createOrderItems($order, $this->valueAsArray($data, 'line_items'));
        $this->createPackages($order, $this->valueAsArray($data, 'packages'));
        $this->createStatusHistory($order, $this->getValue($data, 'status', self::TIKTOK_STATUS_UNPAID));

        return ['created' => true, 'updated' => false, 'order_id' => $order->id];
    }

    protected function updateOrder(Order $order, array $data): array
    {
        $oldStatus = $order->status;
        $newStatus = $this->mapOrderStatus($this->getValue($data, 'status', self::TIKTOK_STATUS_UNPAID));

        $payment = $this->valueAsArray($data, 'payment');
        $recipient = $this->valueAsArray($data, 'recipient_address');

        $order->update([
            'status' => $newStatus,
            'currency' => $this->getValue($payment, 'currency', $order->currency),
            'subtotal' => $this->amountFromMinor($this->getValue($payment, 'original_total_product_price', $this->getValue($payment, 'total_amount'))),
            'discount_amount' => $this->amountFromMinor($this->getValue($payment, 'seller_discount', 0) + $this->getValue($payment, 'platform_discount', 0)),
            'shipping_amount' => $this->amountFromMinor($this->getValue($payment, 'shipping_fee', 0)),
            'tax_amount' => $this->amountFromMinor($this->getValue($payment, 'tax', 0)),
            'total_amount' => $this->amountFromMinor($this->getValue($payment, 'total_amount', 0)),
            'customer_phone' => $this->getValue($recipient, 'phone', $order->customer_phone),
            'shipping_address' => [
                'recipient_name' => $this->getValue($recipient, 'recipient_name'),
                'phone' => $this->getValue($recipient, 'phone'),
                'address1' => $this->getValue($recipient, 'address1'),
                'address2' => $this->getValue($recipient, 'address2'),
                'city' => $this->getValue($recipient, 'city'),
                'state' => $this->getValue($recipient, 'state'),
                'district' => $this->getValue($recipient, 'district'),
                'zip_code' => $this->getValue($recipient, 'zip_code'),
                'country' => $this->getValue($recipient, 'country'),
                'full_address' => $this->getValue($recipient, 'full_address'),
            ],
            'customer_notes' => $this->getValue($data, 'buyer_message', $order->customer_notes),
            'seller_note' => $this->getValue($data, 'seller_note', $order->seller_note),
            'paid_at' => $this->timestampFrom($this->getValue($data, 'paid_time')) ?? $order->paid_at,
            'shipped_at' => $this->timestampFrom($this->getValue($data, 'rts_time')) ?? $order->shipped_at,
            'delivered_at' => $this->timestampFrom($this->getValue($data, 'delivery_time')) ?? $order->delivered_at,
        ]);

        $this->updateOrderItems($order, $this->valueAsArray($data, 'line_items'));
        $this->updatePackages($order, $this->valueAsArray($data, 'packages'));

        if ($oldStatus !== $newStatus) {
            $this->createStatusHistory($order, $newStatus);
        }

        return [
            'created' => false,
            'updated' => true,
            'order_id' => $order->id,
            'status_changed' => $oldStatus !== $newStatus,
        ];
    }

    protected function createOrderItems(Order $order, array $lineItems): void
    {
        foreach ($lineItems as $item) {
            $quantity = $this->resolveQuantity($item);
            $unitPrice = $this->amountFromMinor($this->getValue($item, 'sale_price', $this->getValue($item, 'original_price', 0)));
            $discount = $this->amountFromMinor($this->getValue($item, 'seller_discount', 0) + $this->getValue($item, 'platform_discount', 0));

            OrderItem::create([
                'order_id' => $order->id,
                'external_item_id' => $this->getValue($item, 'id'),
                'sku' => $this->getValue($item, 'sku_id'),
                'product_name' => $this->getValue($item, 'product_name', 'Unknown Product'),
                'variant_name' => $this->getValue($item, 'sku_name'),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount_amount' => $discount,
                'total_amount' => $this->amountFromMinor($this->getValue($item, 'sub_total', $quantity * ($this->getValue($item, 'sale_price', $this->getValue($item, 'original_price', 0))))),
                'image_url' => $this->getValue($item, 'sku_image'),
                'tiktok_sku_info' => [
                    'sku_id' => $this->getValue($item, 'sku_id'),
                    'sku_name' => $this->getValue($item, 'sku_name'),
                    'sku_type' => $this->getValue($item, 'sku_type'),
                    'product_id' => $this->getValue($item, 'product_id'),
                    'inventory_type' => $this->getValue($item, 'inventory_type'),
                ],
            ]);
        }
    }

    protected function updateOrderItems(Order $order, array $lineItems): void
    {
        if (empty($lineItems)) {
            return;
        }

        $order->items()->delete();
        $this->createOrderItems($order, $lineItems);
    }

    protected function createPackages(Order $order, array $packages): void
    {
        foreach ($packages as $pkg) {
            Fulfillment::create([
                'order_id' => $order->id,
                'tracking_number' => $this->getValue($pkg, 'tracking_number'),
                'carrier' => $this->getValue($pkg, 'shipping_provider'),
                'carrier_id' => $this->getValue($pkg, 'shipping_provider_id'),
                'status' => $this->getValue($pkg, 'package_status', 'pending'),
                'shipped_at' => $this->timestampFrom($this->getValue($pkg, 'ship_time')),
                'delivered_at' => $this->timestampFrom($this->getValue($pkg, 'delivery_time')),
                'tiktok_package_data' => [
                    'package_id' => $this->getValue($pkg, 'package_id'),
                    'package_number' => $this->getValue($pkg, 'package_number'),
                    'warehouse_id' => $this->getValue($pkg, 'warehouse_id'),
                    'delivery_option_id' => $this->getValue($pkg, 'delivery_option_id'),
                    'first_mile_tracking_number' => $this->getValue($pkg, 'first_mile_tracking_number'),
                    'first_mile_carrier' => $this->getValue($pkg, 'first_mile_carrier'),
                    'last_mile_tracking_number' => $this->getValue($pkg, 'last_mile_tracking_number'),
                    'last_mile_carrier' => $this->getValue($pkg, 'last_mile_carrier'),
                    'items' => $this->valueAsArray($pkg, 'items'),
                ],
            ]);
        }
    }

    protected function updatePackages(Order $order, array $packages): void
    {
        if (empty($packages)) {
            return;
        }

        $order->fulfillment?->delete();
        $this->createPackages($order, $packages);
    }

    protected function createStatusHistory(Order $order, string $status): void
    {
        OrderStatusHistory::create([
            'order_id' => $order->id,
            'status' => $status,
            'notes' => "Status synced from TikTok: {$status}",
            'created_by' => null,
        ]);
    }

    protected function getValue(?array $data, string $key, $default = null)
    {
        if (!is_array($data) || empty($data)) {
            return $default;
        }

        if (Arr::has($data, $key)) {
            return Arr::get($data, $key);
        }

        $camelKey = Str::camel($key);
        if ($camelKey !== $key && Arr::has($data, $camelKey)) {
            return Arr::get($data, $camelKey);
        }

        return $default;
    }

    protected function valueAsArray(?array $data, string $key): array
    {
        $value = $this->getValue($data, $key, []);

        return is_array($value) ? $value : [];
    }

    protected function amountFromMinor($value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (is_string($value) && str_contains($value, '.')) {
            return (float) $value;
        }

        return ((float) $value) / 100;
    }

    protected function timestampFrom($value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::createFromTimestamp((int) $value);
        } catch (\Exception $e) {
            return null;
        }
    }

    protected function resolveQuantity(array $item): int
    {
        $quantity = $this->getValue($item, 'quantity');
        if ($quantity !== null) {
            return max(1, (int) $quantity);
        }

        $subItems = $this->valueAsArray($item, 'sub_item_info');
        if (!empty($subItems)) {
            $total = 0;
            foreach ($subItems as $subItem) {
                $total += (int) $this->getValue($subItem, 'quantity', 1);
            }

            if ($total > 0) {
                return $total;
            }
        }

        $skuCount = $this->getValue($item, 'sku_count');
        if ($skuCount !== null) {
            return max(1, (int) $skuCount);
        }

        return 1;
    }

    public function mapOrderStatus(string $tiktokStatus): string
    {
        $statusMap = [
            self::TIKTOK_STATUS_UNPAID => Order::STATUS_PENDING,
            self::TIKTOK_STATUS_ON_HOLD => 'on_hold',
            self::TIKTOK_STATUS_AWAITING_SHIPMENT => Order::STATUS_CONFIRMED,
            self::TIKTOK_STATUS_PARTIALLY_SHIPPING => 'partially_shipped',
            self::TIKTOK_STATUS_AWAITING_COLLECTION => Order::STATUS_SHIPPED,
            self::TIKTOK_STATUS_IN_TRANSIT => Order::STATUS_SHIPPED,
            self::TIKTOK_STATUS_DELIVERED => Order::STATUS_DELIVERED,
            self::TIKTOK_STATUS_COMPLETED => Order::STATUS_DELIVERED,
            self::TIKTOK_STATUS_CANCELLED => Order::STATUS_CANCELLED,
        ];

        return $statusMap[strtoupper($tiktokStatus)] ?? Order::STATUS_PENDING;
    }

    public static function getTikTokStatusLabel(string $status): string
    {
        $labels = [
            self::TIKTOK_STATUS_UNPAID => 'Chưa thanh toán',
            self::TIKTOK_STATUS_ON_HOLD => 'Đang chờ xử lý',
            self::TIKTOK_STATUS_AWAITING_SHIPMENT => 'Chờ giao hàng',
            self::TIKTOK_STATUS_PARTIALLY_SHIPPING => 'Giao một phần',
            self::TIKTOK_STATUS_AWAITING_COLLECTION => 'Chờ lấy hàng',
            self::TIKTOK_STATUS_IN_TRANSIT => 'Đang vận chuyển',
            self::TIKTOK_STATUS_DELIVERED => 'Đã giao hàng',
            self::TIKTOK_STATUS_COMPLETED => 'Hoàn thành',
            self::TIKTOK_STATUS_CANCELLED => 'Đã hủy',
        ];

        return $labels[strtoupper($status)] ?? $status;
    }

    protected function getLastSyncTime(): ?Carbon
    {
        $connection = $this->adapter->getConnection();
        if (!$connection || !$connection->last_sync_at) {
            return now()->subHours(24);
        }

        return $connection->last_sync_at;
    }

    protected function updateLastSyncTime(): void
    {
        $connection = $this->adapter->getConnection();
        if ($connection) {
            $connection->update(['last_sync_at' => now()]);
        }
    }

    protected function generateOrderNumber(int $tenantId): string
    {
        $year = date('y');

        $lastOrder = Order::where('tenant_id', $tenantId)
            ->whereYear('created_at', now()->year)
            ->orderBy('order_number', 'desc')
            ->first();

        $sequence = 1;
        if ($lastOrder) {
            $num = substr($lastOrder->order_number, 2);
            $sequence = ((int) $num) + 1;
        }

        return $year . str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
    }

    public function getOrderDetails(array $orderIds): array
    {
        if (!$this->adapter->isConnected()) {
            return [];
        }

        return $this->adapter->getApiClient()->getOrderDetails($orderIds);
    }

    public function checkStatusChanges(Carbon $since): array
    {
        if (!$this->adapter->isConnected()) {
            return [];
        }

        $updatedOrders = [];

        try {
            $orders = $this->fetchOrders($since);

            foreach ($orders as $orderData) {
                $orderId = $orderData['id'] ?? null;
                if (!$orderId) {
                    continue;
                }

                $order = Order::where('external_order_id', $orderId)
                    ->where('store_id', $this->adapter->getConnection()?->store_id)
                    ->first();

                if ($order) {
                    $newStatus = $this->mapOrderStatus($orderData['status'] ?? self::TIKTOK_STATUS_UNPAID);
                    if ($order->status !== $newStatus) {
                        $updatedOrders[] = [
                            'order' => $order,
                            'old_status' => $order->status,
                            'new_status' => $newStatus,
                        ];
                    }
                }
            }
        } catch (\Exception $e) {
            Log::error('TikTok status change check failed', [
                'error' => $e->getMessage(),
            ]);
        }

        return $updatedOrders;
    }

    public function getOrderStats(): array
    {
        $storeId = $this->adapter->getConnection()?->store_id;

        return [
            'total' => Order::where('store_id', $storeId)->count(),
            'pending' => Order::where('store_id', $storeId)->where('status', Order::STATUS_PENDING)->count(),
            'confirmed' => Order::where('store_id', $storeId)->where('status', Order::STATUS_CONFIRMED)->count(),
            'processing' => Order::where('store_id', $storeId)->where('status', Order::STATUS_PROCESSING)->count(),
            'shipped' => Order::where('store_id', $storeId)->where('status', Order::STATUS_SHIPPED)->count(),
            'delivered' => Order::where('store_id', $storeId)->where('status', Order::STATUS_DELIVERED)->count(),
            'cancelled' => Order::where('store_id', $storeId)->where('status', Order::STATUS_CANCELLED)->count(),
        ];
    }
}
