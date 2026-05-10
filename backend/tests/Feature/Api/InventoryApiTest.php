<?php

namespace Tests\Feature\Api;

use Tests\TestCase;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

class InventoryApiTest extends TestCase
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

    public function test_can_list_inventory(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/inventory');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data',
                'meta',
            ]);
    }

    public function test_can_get_inventory_summary(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/inventory/summary');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'total_products',
                'total_value',
                'low_stock_count',
                'out_of_stock_count',
            ]);
    }

    public function test_can_get_low_stock_items(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/inventory/low-stock');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data',
            ]);
    }

    public function test_can_adjust_stock(): void
    {
        $product = \App\Models\Product::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Test Product',
            'sku' => 'TEST-001',
            'price' => 100000,
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/v1/inventory/adjust', [
                'product_id' => $product->id,
                'warehouse_id' => 1,
                'quantity' => 100,
                'type' => 'adjustment',
                'reason' => 'Initial stock',
            ]);

        $response->assertStatus(200);
    }

    public function test_can_list_warehouses(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/warehouses');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data',
            ]);
    }
}
