<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\HppHistory;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\User;
use Database\Seeders\AppSettingSeeder;
use Database\Seeders\FeeSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseStockTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $gudang;

    private User $cs;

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
        $this->gudang = User::factory()->create([
            'role' => Role::Gudang->value,
            'must_change_password' => false,
        ]);
        $this->cs = User::factory()->create([
            'role' => Role::Cs->value,
            'must_change_password' => false,
        ]);
        $this->operatorIklan = User::factory()->create([
            'role' => Role::OperatorIklan->value,
            'must_change_password' => false,
        ]);
    }

    public function test_only_admin_and_gudang_can_access_warehouse_stock_pages(): void
    {
        $this->actingAs($this->gudang)->get('/gudang/stok')->assertOk();
        $this->actingAs($this->gudang)->get('/gudang/stok/barang-masuk')->assertOk();
        $this->actingAs($this->gudang)->get('/gudang/stok/penyesuaian')->assertOk();

        $this->actingAs($this->admin)->get('/gudang/stok')->assertOk();

        $this->actingAs($this->cs)->get('/gudang/stok')->assertForbidden();
        $this->actingAs($this->operatorIklan)->get('/gudang/stok')->assertForbidden();
    }

    public function test_batch_goods_receipt_updates_physical_stock_and_creates_pending_hpp_suggestion_without_changing_active_hpp(): void
    {
        $productA = Product::create([
            'sku' => 'SKU-001',
            'name' => 'Kampas Rem Depan',
            'barcode' => '8990000000011',
            'hpp' => 49000,
            'stock_physical' => 22,
            'stock_reserved' => 0,
            'stock_min' => 5,
            'is_active' => true,
        ]);

        $productB = Product::create([
            'sku' => 'SKU-014',
            'name' => 'Oli Mesin 1L',
            'barcode' => '8990000000014',
            'hpp' => 30000,
            'stock_physical' => 58,
            'stock_reserved' => 0,
            'stock_min' => 10,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->gudang)->post('/gudang/stok/barang-masuk', [
            'supplier' => 'CV Maju Parts',
            'receipt_date' => '2026-12-17',
            'reference_note' => 'NT-2412-081',
            'items' => [
                [
                    'product_id' => $productA->id,
                    'qty' => 40,
                    'buy_hpp_per_pcs' => 50000, // differs from active 49000
                ],
                [
                    'product_id' => $productB->id,
                    'qty' => 60,
                    'buy_hpp_per_pcs' => 30000, // same as active 30000
                ],
            ],
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $productA->refresh();
        $productB->refresh();

        $this->assertSame(62, $productA->stock_physical);
        $this->assertSame(118, $productB->stock_physical);

        // Active HPP must NOT auto-change (PRD 4.1)
        $this->assertSame(49000.0, (float) $productA->hpp);
        $this->assertSame(30000.0, (float) $productB->hpp);

        // Only productA gets a pending HPP suggestion
        $this->assertDatabaseHas('hpp_history', [
            'product_id' => $productA->id,
            'old_hpp' => 49000.00,
            'new_hpp' => 50000.00,
            'status' => 'pending',
            'reference_note' => 'NT-2412-081',
        ]);
        $this->assertSame(0, HppHistory::where('product_id', $productB->id)->where('status', 'pending')->count());

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $productA->id,
            'type' => 'in',
            'qty' => 40,
            'balance_physical_after' => 62,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'goods_receipt',
            'table_name' => 'products',
            'record_id' => $productA->id,
        ]);
    }

    public function test_stock_adjustment_prevents_negative_available_stock_and_records_audit_log(): void
    {
        $product = Product::create([
            'sku' => 'SKU-031',
            'name' => 'Baut M6',
            'hpp' => 1000,
            'stock_physical' => 360,
            'stock_reserved' => 24, // available = 336
            'stock_min' => 20,
            'is_active' => true,
        ]);

        // Attempt to deduct 340 (> available 336) -> must fail
        $failResponse = $this->actingAs($this->gudang)->post('/gudang/stok/penyesuaian', [
            'product_id' => $product->id,
            'adjustment_type' => 'damaged',
            'qty' => 340,
            'reason' => 'Rusak terkena air hujan',
        ]);

        $failResponse->assertSessionHasErrors('qty');
        $product->refresh();
        $this->assertSame(360, $product->stock_physical);

        // Valid deduction of 6 -> physical becomes 354, available becomes 330
        $okResponse = $this->actingAs($this->gudang)->post('/gudang/stok/penyesuaian', [
            'product_id' => $product->id,
            'adjustment_type' => 'damaged',
            'qty' => 6,
            'reason' => 'Kemasan sobek saat bongkar dus',
        ]);

        $okResponse->assertRedirect();
        $okResponse->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame(354, $product->stock_physical);
        $this->assertSame(330, $product->stock_available);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'adjustment',
            'qty' => -6,
            'balance_physical_after' => 354,
        ]);

        $this->assertTrue(
            AuditLog::where('action', 'stock_adjustment')
                ->where('record_id', $product->id)
                ->exists()
        );
    }

    public function test_move_rack_updates_location_and_logs_movement_and_audit(): void
    {
        $oldLocation = Location::create([
            'code' => 'A-03-2',
            'zone' => 'A',
            'rack' => '03',
            'level' => '2',
            'is_active' => true,
        ]);

        $product = Product::create([
            'sku' => 'SKU-001',
            'name' => 'Kampas Rem',
            'hpp' => 50000,
            'stock_physical' => 24,
            'stock_reserved' => 0,
            'stock_min' => 5,
            'location_id' => $oldLocation->id,
            'is_active' => true,
        ]);

        // Moving to same rack should fail validation
        $sameRack = $this->actingAs($this->gudang)->post('/gudang/stok/pindah-rak', [
            'product_id' => $product->id,
            'target_location_code' => 'A-03-2',
            'qty_moved' => 24,
        ]);
        $sameRack->assertSessionHasErrors('target_location_code');

        // Moving to new rack A-04-1 should succeed and auto-create Location
        $okMove = $this->actingAs($this->gudang)->post('/gudang/stok/pindah-rak', [
            'product_id' => $product->id,
            'target_location_code' => 'A-04-1',
            'qty_moved' => 24,
        ]);
        $okMove->assertRedirect();
        $okMove->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame('A-04-1', $product->location->code);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'rack_move',
            'qty' => 24,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'rack_move',
            'record_id' => $product->id,
        ]);
    }

    public function test_stock_opname_requires_reason_on_diff_and_adjusts_stock(): void
    {
        $product = Product::create([
            'sku' => 'SKU-040',
            'name' => 'Spion Beat',
            'hpp' => 25000,
            'stock_physical' => 5,
            'stock_reserved' => 0,
            'stock_min' => 2,
            'is_active' => true,
        ]);

        // Diff without reason must fail
        $fail = $this->actingAs($this->gudang)->post('/gudang/stok/opname', [
            'opname_date' => '2026-12-17',
            'items' => [
                [
                    'product_id' => $product->id,
                    'physical_qty' => 3,
                    'reason' => '',
                ],
            ],
        ]);
        $fail->assertSessionHasErrors('items.0.reason');

        // Diff with reason succeeds
        $ok = $this->actingAs($this->gudang)->post('/gudang/stok/opname', [
            'opname_date' => '2026-12-17',
            'items' => [
                [
                    'product_id' => $product->id,
                    'physical_qty' => 3,
                    'reason' => 'Rusak',
                ],
            ],
        ]);
        $ok->assertRedirect();
        $ok->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame(3, $product->stock_physical);

        $this->assertSame(1, StockOpname::where('product_id', $product->id)->where('diff_qty', -2)->count());
        $this->assertSame(1, StockMovement::where('product_id', $product->id)->where('type', 'adjustment')->where('qty', -2)->count());
    }

    public function test_product_lookup_and_export_movements_work(): void
    {
        $product = Product::create([
            'sku' => 'SKU-999',
            'name' => 'Busi Iridium',
            'barcode' => '8991234599999',
            'hpp' => 40000,
            'stock_physical' => 12,
            'stock_reserved' => 0,
            'stock_min' => 3,
            'is_active' => true,
        ]);

        $this->actingAs($this->gudang)
            ->getJson('/gudang/stok/cari-produk?q=8991234599999')
            ->assertOk()
            ->assertJsonPath('exact.id', $product->id);

        $this->actingAs($this->gudang)
            ->get('/gudang/stok/kartu-stok/ekspor')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }
}
