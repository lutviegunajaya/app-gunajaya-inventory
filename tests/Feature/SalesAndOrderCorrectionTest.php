<?php

namespace Tests\Feature;

use App\Jobs\ProcessBulkStatusImportJob;
use App\Models\Courier;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SalesAndOrderCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $cs;
    private Store $store;
    private Courier $courier;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'must_change_password' => false]);
        $this->cs = User::factory()->create(['role' => 'cs', 'is_active' => true, 'must_change_password' => false]);

        $this->store = Store::create(['name' => 'Arshad Motor', 'platform' => 'shopee', 'is_active' => true]);
        UserStore::create(['user_id' => $this->cs->id, 'store_id' => $this->store->id, 'role_context' => 'cs']);

        $this->courier = Courier::create([
            'official_name' => 'SPX',
            'aliases' => ['Shopee Express'],
            'pickup_sessions' => ['12:00', '16:00'],
            'ready_before_minutes' => 60,
            'is_active' => true,
        ]);

        $location = Location::create(['code' => 'A-01-1', 'zone' => 'A', 'rack' => '01', 'level' => '1']);
        $this->product = Product::create([
            'sku' => 'SKU-TEST-01',
            'name' => 'Kampas Rem',
            'category' => 'Rem',
            'barcode' => '8991234567890',
            'hpp' => 50000,
            'stock_physical' => 20,
            'stock_reserved' => 2,
            'stock_min' => 5,
            'location_id' => $location->id,
            'unit' => 'pcs',
            'is_active' => true,
        ]);
    }

    private function createOrder(array $overrides = []): Order
    {
        $order = Order::create(array_merge([
            'store_id' => $this->store->id,
            'cs_id' => $this->cs->id,
            'courier_id' => $this->courier->id,
            'no_pesanan' => 'ORD-'.uniqid(),
            'tanggal' => now()->toDateString(),
            'nama_penerima' => 'Budi',
            'status_gudang' => 'menunggu_packing',
            'status_pesanan' => 'sedang_diproses',
            'pickup_session' => '12:00',
            'total_jual' => 100000,
            'total_hpp' => 50000,
            'platform_fee_pct_snapshot' => 22.5,
            'platform_fee_amount' => 22500,
            'marketplace_fixed_fee_snapshot' => 1250,
            'refund_fixed_fee_snapshot' => true,
            'packing_fee_snapshot' => 600,
            'ad_benchmark_pct_snapshot' => 11,
            'return_benchmark_pct_snapshot' => 9,
            'target_margin_pct_snapshot' => 13,
            'net_profit' => 25650,
            'margin_pct' => 25.65,
            'warning_type' => 'low_margin',
        ], $overrides));

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'qty' => 2,
            'harga_jual_per_pcs' => 50000,
            'hpp_snapshot' => 25000,
            'subtotal' => 100000,
        ]);

        return $order;
    }

    public function test_cs_can_view_sales_page_and_order_detail(): void
    {
        $order = $this->createOrder();

        $this->actingAs($this->cs)
            ->get('/penjualan')
            ->assertOk();

        $this->actingAs($this->cs)
            ->getJson("/penjualan/{$order->id}/rincian")
            ->assertOk()
            ->assertJsonPath('order.no_pesanan', $order->no_pesanan);
    }

    public function test_cancelling_order_releases_reserved_stock(): void
    {
        $order = $this->createOrder();

        $this->actingAs($this->cs)
            ->post("/penjualan/{$order->id}/status", [
                'status' => 'dibatalkan',
                'reason' => 'Pembeli batal',
            ])
            ->assertRedirect();

        $this->assertEquals('dibatalkan', $order->fresh()->status_pesanan);
        $this->assertEquals(0, $this->product->fresh()->stock_reserved);
    }

    public function test_cs_cannot_mark_order_as_sedang_dikirim(): void
    {
        $order = $this->createOrder();

        $this->actingAs($this->cs)
            ->post("/penjualan/{$order->id}/status", [
                'status' => 'sedang_dikirim',
            ])
            ->assertSessionHasErrors('status');
    }

    public function test_cs_can_mark_order_as_return(): void
    {
        $order = $this->createOrder(['status_gudang' => 'diterima_kurir', 'status_pesanan' => 'sedang_dikirim']);

        $this->actingAs($this->cs)
            ->post("/penjualan/{$order->id}/retur", [
                'reason' => 'Pembeli menolak paket',
                'has_marketplace_tag' => true,
                'shipping_bearer' => 'seller',
                'return_shipping_cost' => 12000,
            ])
            ->assertRedirect();

        $this->assertEquals('retur', $order->fresh()->status_pesanan);
        $this->assertDatabaseHas('returns', [
            'order_id' => $order->id,
            'shipping_bearer' => 'seller',
            'return_shipping_cost' => 12000,
        ]);
    }

    public function test_admin_can_review_warning_and_apply_order_correction(): void
    {
        $order = $this->createOrder([
            'status_pesanan' => 'pesanan_selesai',
            'status_gudang' => 'diterima_kurir',
            'warning_type' => 'negative_profit',
            'net_profit' => -5000,
        ]);

        $this->actingAs($this->admin)
            ->get('/order-peringatan')
            ->assertOk();

        $this->actingAs($this->admin)
            ->post("/order-peringatan/{$order->id}/tinjau", ['admin_review_notes' => 'Sudah dicek'])
            ->assertRedirect();

        $this->assertTrue($order->fresh()->is_reviewed_by_admin);

        $this->actingAs($this->admin)
            ->post("/koreksi-order/{$order->id}", [
                'correction_type' => 'unlock_completed',
                'new_status' => 'sedang_dikirim',
                'reason' => 'Pembeli mengajukan retur di marketplace',
            ])
            ->assertRedirect('/penjualan');

        $this->assertEquals('sedang_dikirim', $order->fresh()->status_pesanan);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'koreksi_order',
            'table_name' => 'orders',
            'record_id' => $order->id,
        ]);
    }

    public function test_bulk_status_csv_preview_and_confirm_dispatches_job(): void
    {
        Queue::fake();

        $order = $this->createOrder(['no_pesanan' => '2412160001']);
        $csv = "no_pesanan,status\n2412160001,Pesanan Selesai\n9999999999,Pesanan Selesai\n";
        $file = UploadedFile::fake()->createWithContent('status.csv', $csv);

        $preview = $this->actingAs($this->cs)
            ->postJson('/penjualan/ubah-status-massal/pratinjau', [
                'store_id' => $this->store->id,
                'file' => $file,
            ])
            ->assertOk()
            ->json();

        $this->assertEquals(1, $preview['valid_count']);
        $this->assertEquals(1, $preview['failed_count']);

        $this->actingAs($this->cs)
            ->post('/penjualan/ubah-status-massal/konfirmasi', [
                'store_id' => $this->store->id,
                'filename' => 'status.csv',
                'total_rows' => 2,
                'valid_rows' => $preview['valid_rows'],
                'failed_rows' => $preview['failed_rows'],
            ])
            ->assertRedirect();

        Queue::assertPushed(ProcessBulkStatusImportJob::class);
    }
}
