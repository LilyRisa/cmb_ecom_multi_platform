<?php

namespace Tests\Feature\Api;

use Tests\TestCase;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ProductApiTest extends TestCase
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

    public function test_can_list_products(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/products');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data',
                'meta',
            ]);
    }

    public function test_can_create_product(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/v1/products', [
                'name' => 'New Product',
                'sku' => 'NEW-001',
                'price' => 100000,
                'description' => 'Test product',
            ]);

        $response->assertStatus(201)
            ->assertJsonFragment([
                'name' => 'New Product',
                'sku' => 'NEW-001',
            ]);
    }

    public function test_can_update_product(): void
    {
        $product = \App\Models\Product::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Original Name',
            'sku' => 'ORIG-001',
            'price' => 100000,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/v1/products/{$product->id}", [
                'name' => 'Updated Name',
                'price' => 150000,
            ]);

        $response->assertStatus(200)
            ->assertJsonFragment([
                'name' => 'Updated Name',
                'price' => 150000,
            ]);
    }

    public function test_can_delete_product(): void
    {
        $product = \App\Models\Product::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'To Delete',
            'sku' => 'DEL-001',
            'price' => 100000,
        ]);

        $response = $this->actingAs($this->user)
            ->deleteJson("/api/v1/products/{$product->id}");

        $response->assertStatus(204);
    }

    public function test_validation_error_on_create(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/v1/products', [
                'name' => '',
                'sku' => '',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'sku']);
    }
}
