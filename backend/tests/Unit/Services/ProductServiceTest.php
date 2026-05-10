<?php

namespace Tests\Unit\Services;

use Tests\TestCase;
use App\Services\Product\ProductService;
use App\Models\Product;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ProductServiceTest extends TestCase
{
    use RefreshDatabase;

    protected ProductService $productService;
    protected Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->tenant = Tenant::create([
            'name' => 'Test Tenant',
            'domain' => 'test.local',
            'database' => 'test_db',
        ]);
        
        $this->productService = new ProductService($this->tenant);
    }

    public function test_can_create_product(): void
    {
        $data = [
            'name' => 'Test Product',
            'sku' => 'TEST-001',
            'description' => 'Test Description',
            'price' => 100000,
            'cost' => 50000,
        ];

        $product = $this->productService->create($data);

        $this->assertInstanceOf(Product::class, $product);
        $this->assertEquals('Test Product', $product->name);
        $this->assertEquals('TEST-001', $product->sku);
        $this->assertEquals(100000, $product->price);
    }

    public function test_can_update_product(): void
    {
        $product = Product::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Original Name',
            'sku' => 'ORIG-001',
            'price' => 100000,
        ]);

        $updated = $this->productService->update($product->id, [
            'name' => 'Updated Name',
            'price' => 150000,
        ]);

        $this->assertEquals('Updated Name', $updated->name);
        $this->assertEquals(150000, $updated->price);
    }

    public function test_can_delete_product(): void
    {
        $product = Product::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'To Delete',
            'sku' => 'DEL-001',
            'price' => 100000,
        ]);

        $result = $this->productService->delete($product->id);

        $this->assertTrue($result);
        $this->assertNull(Product::find($product->id));
    }

    public function test_can_list_products_with_pagination(): void
    {
        Product::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Product 1',
            'sku' => 'P1',
            'price' => 100000,
        ]);

        Product::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Product 2',
            'sku' => 'P2',
            'price' => 200000,
        ]);

        $products = $this->productService->list(['per_page' => 10]);

        $this->assertEquals(2, $products->total());
    }

    public function test_can_duplicate_product(): void
    {
        $original = Product::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Original',
            'sku' => 'ORIG',
            'price' => 100000,
        ]);

        $duplicate = $this->productService->duplicate($original->id);

        $this->assertNotEquals($original->id, $duplicate->id);
        $this->assertEquals('Original (Copy)', $duplicate->name);
        $this->assertNotEquals($original->sku, $duplicate->sku);
    }
}
