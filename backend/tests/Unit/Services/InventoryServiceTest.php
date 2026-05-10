<?php

namespace Tests\Unit\Services;

use Tests\TestCase;
use App\Services\Inventory\InventoryService;
use App\Models\Product;
use App\Models\Warehouse;
use App\Models\Inventory;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;

class InventoryServiceTest extends TestCase
{
    use RefreshDatabase;

    protected InventoryService $inventoryService;
    protected Tenant $tenant;
    protected Warehouse $warehouse;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->tenant = Tenant::create([
            'name' => 'Test Tenant',
            'domain' => 'test.local',
            'database' => 'test_db',
        ]);

        $this->warehouse = Warehouse::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Test Warehouse',
            'code' => 'WH001',
            'address' => 'Test Address',
            'is_default' => true,
        ]);

        $this->product = Product::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Test Product',
            'sku' => 'TEST-001',
            'price' => 100000,
        ]);

        $this->inventoryService = new InventoryService($this->tenant);
    }

    public function test_can_adjust_stock(): void
    {
        $result = $this->inventoryService->adjustStock(
            $this->product->id,
            $this->warehouse->id,
            100,
            'initial',
            'Test adjustment'
        );

        $this->assertTrue($result);
        $this->assertEquals(100, $this->product->inventoryFor($this->warehouse->id)->quantity);
    }

    public function test_can_transfer_stock(): void
    {
        $warehouse2 = Warehouse::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Second Warehouse',
            'code' => 'WH002',
            'is_default' => false,
        ]);

        $this->inventoryService->adjustStock(
            $this->product->id,
            $this->warehouse->id,
            100,
            'initial'
        );

        $result = $this->inventoryService->transferStock(
            $this->product->id,
            $this->warehouse->id,
            $warehouse2->id,
            50,
            'Transfer test'
        );

        $this->assertTrue($result);
        $this->assertEquals(50, $this->product->inventoryFor($this->warehouse->id)->quantity);
        $this->assertEquals(50, $this->product->inventoryFor($warehouse2->id)->quantity);
    }

    public function test_low_stock_detection(): void
    {
        $this->inventoryService->adjustStock(
            $this->product->id,
            $this->warehouse->id,
            5,
            'initial'
        );

        $lowStockItems = $this->inventoryService->getLowStock($this->warehouse->id, 10);

        $this->assertGreaterThan(0, $lowStockItems->count());
        $this->assertTrue($lowStockItems->contains('product_id', $this->product->id));
    }

    public function test_inventory_valuation(): void
    {
        $this->inventoryService->adjustStock(
            $this->product->id,
            $this->warehouse->id,
            10,
            'initial'
        );

        $valuation = $this->inventoryService->getValuation($this->warehouse->id);

        $this->assertArrayHasKey('total_value', $valuation);
        $this->assertArrayHasKey('total_items', $valuation);
        $this->assertEquals(10 * 100000, $valuation['total_value']);
    }
}
