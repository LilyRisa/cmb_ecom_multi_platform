<?php

namespace Tests\Unit\Services;

use Tests\TestCase;
use App\Services\Order\OrderService;
use App\Models\Order;
use App\Models\Product;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;

class OrderServiceTest extends TestCase
{
    use RefreshDatabase;

    protected OrderService $orderService;
    protected Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->tenant = Tenant::create([
            'name' => 'Test Tenant',
            'domain' => 'test.local',
            'database' => 'test_db',
        ]);
        
        $this->orderService = new OrderService($this->tenant);
    }

    public function test_can_create_order(): void
    {
        $product = Product::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Test Product',
            'sku' => 'TEST-001',
            'price' => 100000,
        ]);

        $data = [
            'customer_name' => 'John Doe',
            'customer_phone' => '0912345678',
            'customer_address' => '123 Test St',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'price' => 100000,
                ],
            ],
            'total_amount' => 200000,
            'payment_method' => 'cod',
        ];

        $order = $this->orderService->create($data);

        $this->assertInstanceOf(Order::class, $order);
        $this->assertEquals('John Doe', $order->customer_name);
        $this->assertEquals('pending', $order->status);
        $this->assertCount(1, $order->items);
    }

    public function test_can_update_order_status(): void
    {
        $order = Order::create([
            'tenant_id' => $this->tenant->id,
            'order_number' => 'ORD-' . time(),
            'customer_name' => 'Test Customer',
            'customer_phone' => '0912345678',
            'customer_address' => 'Test Address',
            'total_amount' => 100000,
            'status' => 'pending',
        ]);

        $updated = $this->orderService->updateStatus($order->id, 'processing');

        $this->assertEquals('processing', $updated->status);
    }

    public function test_can_cancel_order(): void
    {
        $order = Order::create([
            'tenant_id' => $this->tenant->id,
            'order_number' => 'ORD-' . time(),
            'customer_name' => 'Test Customer',
            'customer_phone' => '0912345678',
            'customer_address' => 'Test Address',
            'total_amount' => 100000,
            'status' => 'pending',
        ]);

        $cancelled = $this->orderService->cancel($order->id, 'Customer requested');

        $this->assertEquals('cancelled', $cancelled->status);
        $this->assertEquals('Customer requested', $cancelled->cancel_reason);
    }

    public function test_order_creates_status_history(): void
    {
        $order = Order::create([
            'tenant_id' => $this->tenant->id,
            'order_number' => 'ORD-' . time(),
            'customer_name' => 'Test Customer',
            'customer_phone' => '0912345678',
            'customer_address' => 'Test Address',
            'total_amount' => 100000,
            'status' => 'pending',
        ]);

        $this->orderService->updateStatus($order->id, 'processing');
        $this->orderService->updateStatus($order->id, 'shipped');

        $this->assertCount(3, $order->statusHistory); // initial + 2 updates
    }
}
