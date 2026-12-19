<?php

namespace Tests\Feature\CS;

use App\Enums\Role;
use App\Models\Courier;
use App\Models\FeeSetting;
use App\Models\Location;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class OrderInputAndBulkTest extends TestCase
{
    use RefreshDatabase;

    private User $csUser;

    private Store $store;

    private Store $otherStore;

    private Courier $courier;

    private Product $productA;

    private Product $productB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->csUser = User::factory()->create([
            'role' => Role::Cs->value,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->store = Store::create([
            'name' => 'Arshad Motor',
            'platform' => 'shopee',
            'is_active' => true,
        ]);

        $this->otherStore = Store::create([
            'name' => 'Toko Z',
            'platform' => 'tiktok_shop',
            'is_active' => true,
        ]);

        UserStore::create([
            'user_id' => $this->csUser->id,
            'store_id' => $this->store->id,
            'role_context' => 'cs',
        ]);

        FeeSetting::create([
            'store_id' => null,
            'marketplace_fixed_fee' => 1250,
            'refund_fixed_fee_on_return' => true,
            'packing_fee' => 600,
            'platform_fee_pct' => 22.50,
            'ad_benchmark_pct' => 11.00,
            'return_benchmark_pct' => 9.00,
            'target_margin_pct' => 13.00,
            'wholesale_hpp_limit' => 2000,
            'effective_from' => now()->subDay()->toDateString(),
        ]);

        $this->courier = Courier::create([
            'official_name' => 'SPX',
            'aliases' => ['Shopee Express', 'SPX Express'],
            'pickup_sessions' => ['12:00', '16:00'],
            'ready_before_minutes' => 60,
            'is_active' => true,
        ]);

        $location = Location::create([
            'code' => 'A-01-1',
            'zone' => 'A',
            'rack' => '01',
            'level' => '1',
        ]);

        $this->productA = Product::create([
            'sku' => 'SKU-001',
            'name' => 'Kampas Rem',
            'category' => 'Otomotif',
            'barcode' => '899100000001',
            'hpp' => 50000,
            'stock_physical' => 20,
            'stock_reserved' => 0,
            'stock_min' => 5,
            'location_id' => $location->id,
            'unit' => 'pcs',
            'is_active' => true,
        ]);

        $this->productB = Product::create([
            'sku' => 'SKU-014',
            'name' => 'Busi Iridium',
            'category' => 'Otomotif',
            'barcode' => '899100000014',
            'hpp' => 40000,
            'stock_physical' => 10,
            'stock_reserved' => 0,
            'stock_min' => 2,
            'location_id' => $location->id,
            'unit' => 'pcs',
            'is_active' => true,
        ]);
    }

    public function test_cs_can_create_order_reserves_stock_and_calculates_profit_snapshot(): void
    {
        $response = $this->actingAs($this->csUser)->post('/order', [
            'store_id' => $this->store->id,
            'no_pesanan' => '2412160001',
            'nama_penerima' => 'Budi',
            'courier_id' => $this->courier->id,
            'no_resi' => '',
            'catatan' => 'Packing rapi',
            'items' => [
                [
                    'product_id' => $this->productA->id,
                    'qty' => 2,
                    'harga_jual_per_pcs' => 125000,
                ],
                [
                    'product_id' => $this->productB->id,
                    'qty' => 1,
                    'harga_jual_per_pcs' => 89000,
                ],
            ],
        ]);

        $response->assertRedirect('/order/buat');

        $order = Order::withoutGlobalScope('store')->where('no_pesanan', '2412160001')->firstOrFail();
        // Total jual = 250.000 + 89.000 = 339.000
        // Total HPP = 100.000 + 40.000 = 140.000
        // Platform 22.5% = 76.275
        // Fixed = 1.250 + 600 = 1.850
        // Net profit = 339.000 - 140.000 - 76.275 - 1.850 = 120.875
        $this->assertEquals(339000.00, (float) $order->total_jual);
        $this->assertEquals(140000.00, (float) $order->total_hpp);
        $this->assertEquals(76275.00, (float) $order->platform_fee_amount);
        $this->assertEquals(120875.00, (float) $order->net_profit);
        $this->assertEquals('none', $order->warning_type);
        $this->assertEquals('menunggu_packing', $order->status_gudang);
        $this->assertEquals('sedang_diproses', $order->status_pesanan);

        $this->productA->refresh();
        $this->productB->refresh();
        $this->assertEquals(2, $this->productA->stock_reserved);
        $this->assertEquals(1, $this->productB->stock_reserved);
    }

    public function test_negative_profit_requires_cs_warning_reason(): void
    {
        $response = $this->actingAs($this->csUser)->post('/order', [
            'store_id' => $this->store->id,
            'no_pesanan' => '2412160002',
            'nama_penerima' => 'Sari',
            'courier_id' => $this->courier->id,
            'items' => [
                [
                    'product_id' => $this->productA->id,
                    'qty' => 1,
                    'harga_jual_per_pcs' => 30000, // HPP 50.000 -> rugi
                ],
            ],
        ]);

        $response->assertSessionHasErrors('cs_warning_reason');
        $this->assertDatabaseCount('orders', 0);

        $okResponse = $this->actingAs($this->csUser)->post('/order', [
            'store_id' => $this->store->id,
            'no_pesanan' => '2412160002',
            'nama_penerima' => 'Sari',
            'courier_id' => $this->courier->id,
            'cs_warning_reason' => 'Promo cuci gudang',
            'items' => [
                [
                    'product_id' => $this->productA->id,
                    'qty' => 1,
                    'harga_jual_per_pcs' => 30000,
                ],
            ],
        ]);

        $okResponse->assertRedirect('/order/buat');
        $order = Order::withoutGlobalScope('store')->where('no_pesanan', '2412160002')->firstOrFail();
        $this->assertEquals('negative_profit', $order->warning_type);
        $this->assertEquals('Promo cuci gudang', $order->cs_warning_reason);
    }

    public function test_edit_order_preserves_old_hpp_snapshot_and_uses_active_hpp_for_new_items(): void
    {
        $this->actingAs($this->csUser)->post('/order', [
            'store_id' => $this->store->id,
            'no_pesanan' => 'SP2412170042',
            'nama_penerima' => 'Andi',
            'courier_id' => $this->courier->id,
            'items' => [
                [
                    'product_id' => $this->productA->id,
                    'qty' => 1,
                    'harga_jual_per_pcs' => 116500,
                ],
            ],
        ]);

        $order = Order::withoutGlobalScope('store')->where('no_pesanan', 'SP2412170042')->firstOrFail();

        // Admin changes active HPP of productA and productB after order was created
        $this->productA->update(['hpp' => 60000]);
        $this->productB->update(['hpp' => 45000]);

        $editResponse = $this->actingAs($this->csUser)->put("/order/{$order->id}", [
            'nama_penerima' => 'Andi',
            'courier_id' => $this->courier->id,
            'no_resi' => 'SPX123456',
            'edit_reason' => 'Pembeli minta tambah 1 busi',
            'items' => [
                [
                    'product_id' => $this->productA->id,
                    'qty' => 2, // existing item qty increased, must keep old HPP 50.000
                    'harga_jual_per_pcs' => 116500,
                ],
                [
                    'product_id' => $this->productB->id,
                    'qty' => 1, // new item, must use active HPP 45.000
                    'harga_jual_per_pcs' => 94000,
                ],
            ],
        ]);

        $editResponse->assertRedirect("/order/{$order->id}/edit");

        $order->refresh();
        $itemA = $order->items()->where('product_id', $this->productA->id)->firstOrFail();
        $itemB = $order->items()->where('product_id', $this->productB->id)->firstOrFail();

        $this->assertEquals(50000.00, (float) $itemA->hpp_snapshot);
        $this->assertEquals(45000.00, (float) $itemB->hpp_snapshot);
        $this->assertEquals(145000.00, (float) $order->total_hpp);

        $this->productA->refresh();
        $this->productB->refresh();
        $this->assertEquals(2, $this->productA->stock_reserved);
        $this->assertEquals(1, $this->productB->stock_reserved);

        // Lock edit once status_gudang becomes proses_packing
        $order->update(['status_gudang' => 'proses_packing']);
        $this->actingAs($this->csUser)
            ->get("/order/{$order->id}/edit")
            ->assertForbidden();
    }

    public function test_bulk_order_csv_validates_all_or_nothing_per_order_and_imports_via_queue(): void
    {
        $csvContent = implode("\n", [
            'no_pesanan;sku;qty;harga_jual;nama_penerima;kurir;no_resi;catatan',
            'BULK-001;SKU-001;2;125000;Budi;SPX;;',
            'BULK-001;SKU-014;1;89000;Budi;SPX;;',
            'BULK-002;SKU-001;1;125000;Sari;SPX;;',
            'BULK-002;SKU-TIDAK-ADA;1;50000;Sari;SPX;;', // causes entire BULK-002 to fail
        ]);

        $file = UploadedFile::fake()->createWithContent('bulk_test.csv', $csvContent);

        $previewRes = $this->actingAs($this->csUser)->postJson('/order/bulk/pratinjau', [
            'store_id' => $this->store->id,
            'file' => $file,
        ]);

        $previewRes->assertOk()
            ->assertJsonPath('total_rows', 4)
            ->assertJsonPath('valid_rows', 2)
            ->assertJsonPath('failed_rows', 2)
            ->assertJsonPath('valid_orders_count', 1)
            ->assertJsonPath('failed_orders_count', 1);

        $token = $previewRes->json('preview_token');

        $confirmRes = $this->actingAs($this->csUser)->postJson('/order/bulk/konfirmasi', [
            'preview_token' => $token,
        ]);

        $confirmRes->assertOk();

        $this->assertDatabaseHas('orders', [
            'store_id' => $this->store->id,
            'no_pesanan' => 'BULK-001',
        ]);
        $this->assertDatabaseMissing('orders', [
            'store_id' => $this->store->id,
            'no_pesanan' => 'BULK-002',
        ]);

        $this->productA->refresh();
        $this->productB->refresh();
        $this->assertEquals(2, $this->productA->stock_reserved);
        $this->assertEquals(1, $this->productB->stock_reserved);
    }
}
