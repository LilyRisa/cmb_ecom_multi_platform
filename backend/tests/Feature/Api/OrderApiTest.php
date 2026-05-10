<?php

namespace Tests\Feature\Api;

use Tests\TestCase;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

class OrderApiTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->tenant = Tenant::create([
            'name' => 'Test Tenant',
            'domain' => 'test.local',
            'database' => 'test_db',
        ]);

        $this->user = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);
    }

    public function test_can_list_orders(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/orders');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data',
                'meta',
            ]);
    }

    public function test_can_create_order(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/v1/orders', [
                'customer_name' => 'John Doe',
                'customer_phone' => '0912345678',
                'customer_address' => '123 Test St',
                'items' => [
                    [
                        'product_id' => 1,
                        'quantity' => 2,
                        'price' => 100000,
                    ],
                ],
                'total_amount' => 200000,
                'payment_method' => 'cod',
            ]);

        $response->assertStatus(201);
    }

    public function test_can_update_order_status(): void
    {
        $order = \App\Models\Order::create([
            'tenant_id' => $this->tenant->id,
            'order_number' => 'ORD-' . time(),
            'customer_name' => 'Test Customer',
            'customer_phone' => '0912345678',
            'customer_address' => 'Test Address',
            'total_amount' => 100000,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->user)
            ->postJson("/api/v1/orders/{$order->id}/status", [
                'status' => 'processing',
            ]);

        $response->assertStatus(200)
            ->assertJsonFragment(['status' => 'processing']);
    }

    public function test_can_cancel_order(): void
    {
        $order = \App\Models\Order::create([
            'tenant_id' => $this->tenant->id,
            'order_number' => 'ORD-' . time(),
            'customer_name' => 'Test Customer',
            'customer_phone' => '0912345678',
            'customer_address' => 'Test Address',
            'total_amount' => 100000,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->user)
            ->postJson("/api/v1/orders/{$order->id}/cancel", [
                'reason' => 'Customer requested cancellation',
            ]);

        $response->assertStatus(200)
            ->assertJsonFragment([
                'status' => 'cancelled',
                'cancel_reason' => 'Customer requested cancellation',
            ]);
    }

    public function test_can_get_order_stats(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/orders/stats');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'total_orders',
                'pending_orders',
                'processing_orders',
                'completed_orders',
                'cancelled_orders',
                'total_revenue',
            ]);
    }
}
