<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Exceptions\InsufficientStockException;
use App\Models\AuditLog;
use App\Models\HppHistory;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductService;
use App\Services\StockService;
use Database\Seeders\AppSettingSeeder;
use Database\Seeders\FeeSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductCatalogAndStockTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cs;

    private User $gudang;

    private User $operatorIklan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(FeeSettingSeeder::class);
        $this->seed(AppSettingSeeder::class);

        $this->admin = User::factory()->create([
            'role' => Role::Admin->value,
            'must_change_password' => false,
        ]);
        $this->cs = User::factory()->create([
            'role' => Role::Cs->value,
            'must_change_password' => false,
        ]);
        $this->gudang = User::factory()->create([
            'role' => Role::Gudang->value,
            'must_change_password' => false,
        ]);
        $this->operatorIklan = User::factory()->create([
            'role' => Role::OperatorIklan->value,
            'must_change_password' => false,
        ]);
    }

    public function test_admin_can_create_wholesale_product_with_synced_tiers_and_audit_log(): void
    {
        $response = $this->actingAs($this->admin)->post('/produk', [
            'sku' => 'SKU-031',
            'name' => 'Baut M6',
            'category' => 'Baut dan mur',
            'barcode' => '8991234500317',
            'hpp' => 1000,
            'stock_physical' => 360,
            'stock_min' => 60,
            'location_code' => 'C-12-1',
            'unit' => 'pcs',
            'weight_g' => 8,
            'dimensions_cm' => '1 x 1 x 3',
            'packing_notes' => 'Masukkan kantong plastik per 12 pcs',
        ]);

        $product = Product::where('sku', 'SKU-031')->firstOrFail();
        $response->assertRedirect(route('products.show', $product));

        $this->assertEquals(1000.0, (float) $product->hpp);
        $this->assertEquals('C-12-1', $product->location?->code);
        $this->assertCount(4, $product->priceTiers);
        $this->assertEquals(
            [6400.0, 4300.0, 3100.0, 2700.0],
            $product->priceTiers->pluck('price_per_pcs')->map(fn ($v) => (float) $v)->all(),
        );

        $this->assertDatabaseHas('hpp_history', [
            'product_id' => $product->id,
            'new_hpp' => 1000.00,
            'status' => 'applied',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'table_name' => 'products',
            'record_id' => $product->id,
            'action' => 'create',
        ]);
    }

    public function test_rbac_allows_cs_and_gudang_to_view_only_and_blocks_operator_iklan(): void
    {
        $product = app(ProductService::class)->createProduct([
            'sku' => 'SKU-001',
            'name' => 'Kampas Rem',
            'hpp' => 50000,
            'stock_physical' => 26,
            'stock_min' => 10,
            'location_code' => 'A-03-2',
        ], $this->admin->id);

        // CS and Gudang can view catalog and preview
        $this->actingAs($this->cs)->get('/produk')->assertOk();
        $this->actingAs($this->cs)->get("/produk/{$product->id}")->assertOk();
        $this->actingAs($this->gudang)->get('/produk')->assertOk();
        $this->actingAs($this->gudang)->get("/produk/{$product->id}")->assertOk();

        // CS and Gudang cannot create/edit/update product
        $this->actingAs($this->cs)->get('/produk/tambah')->assertForbidden();
        $this->actingAs($this->cs)->put("/produk/{$product->id}", [
            'sku' => 'SKU-001',
            'name' => 'Kampas Rem',
            'hpp' => 45000,
        ])->assertForbidden();
        $this->actingAs($this->gudang)->get("/produk/{$product->id}/ubah")->assertForbidden();

        // Operator Iklan is blocked from catalog completely
        $this->actingAs($this->operatorIklan)->get('/produk')->assertForbidden();
        $this->actingAs($this->operatorIklan)->get("/produk/{$product->id}")->assertForbidden();
    }

    public function test_goods_receipt_creates_pending_hpp_suggestion_and_admin_can_apply_or_ignore(): void
    {
        $product = app(ProductService::class)->createProduct([
            'sku' => 'SKU-032',
            'name' => 'Mur M6',
            'hpp' => 1000,
            'stock_physical' => 100,
            'stock_min' => 20,
        ], $this->admin->id);

        /** @var StockService $stockService */
        $stockService = app(StockService::class);
        $stockService->recordGoodsReceipt(
            $product,
            50,
            1200,
            'NT-2412-081',
            'CV Maju Jaya',
            $this->gudang->id,
        );

        $product->refresh();
        $this->assertEquals(150, $product->stock_physical);
        // Active HPP must NOT auto-change on goods receipt (PRD 4.1)
        $this->assertEquals(1000.0, (float) $product->hpp);

        $suggestion = HppHistory::where('product_id', $product->id)
            ->where('status', 'pending')
            ->firstOrFail();

        // Admin applies suggestion
        $this->actingAs($this->admin)
            ->post("/produk/{$product->id}/saran-hpp/{$suggestion->id}/terapkan")
            ->assertRedirect();

        $product->refresh();
        $suggestion->refresh();
        $this->assertEquals(1200.0, (float) $product->hpp);
        $this->assertEquals('applied', $suggestion->status);
        $this->assertTrue(
            AuditLog::where('table_name', 'products')
                ->where('record_id', $product->id)
                ->where('action', 'apply_hpp_suggestion')
                ->exists()
        );
    }

    public function test_stock_service_enforces_lock_for_update_integrity_on_reserve_release_and_deduct(): void
    {
        $product = app(ProductService::class)->createProduct([
            'sku' => 'SKU-050',
            'name' => 'Oli Mesin 1L',
            'hpp' => 30000,
            'stock_physical' => 10,
            'stock_min' => 3,
        ], $this->admin->id);

        /** @var StockService $stockService */
        $stockService = app(StockService::class);

        // Reserve 6 pcs
        $stockService->reserveStock(
            [['product_id' => $product->id, 'qty' => 6]],
            'order',
            1,
            $this->cs->id,
        );
        $product->refresh();
        $this->assertEquals(10, $product->stock_physical);
        $this->assertEquals(6, $product->stock_reserved);
        $this->assertEquals(4, $product->stock_available);

        // Attempting to reserve 5 more when only 4 available must throw InsufficientStockException
        $this->expectException(InsufficientStockException::class);
        try {
            $stockService->reserveStock(
                [['product_id' => $product->id, 'qty' => 5]],
                'order',
                2,
                $this->cs->id,
            );
        } finally {
            $product->refresh();
            $this->assertEquals(6, $product->stock_reserved);

            // Release 2 pcs
            $stockService->releaseStock(
                [['product_id' => $product->id, 'qty' => 2]],
                'order',
                1,
                $this->cs->id,
            );
            $product->refresh();
            $this->assertEquals(4, $product->stock_reserved);
            $this->assertEquals(6, $product->stock_available);

            // Handover deducts 4 pcs from physical and reserved
            $stockService->deductPhysicalStock(
                [['product_id' => $product->id, 'qty' => 4]],
                'order',
                1,
                $this->gudang->id,
            );
            $product->refresh();
            $this->assertEquals(6, $product->stock_physical);
            $this->assertEquals(0, $product->stock_reserved);
            $this->assertEquals(6, $product->stock_available);
        }
    }
}
