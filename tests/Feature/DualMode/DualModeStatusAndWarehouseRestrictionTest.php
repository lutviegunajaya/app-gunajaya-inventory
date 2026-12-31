<?php

namespace Tests\Feature\DualMode;

use App\Models\AuditLog;
use App\Models\Courier;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class DualModeStatusAndWarehouseRestrictionTest extends TestCase
{
    use RefreshDatabase;

    private function createOrderForStore(Store $store, User $cs, Courier $courier, Product $product, string $noPesanan, string $statusGudang = 'menunggu_packing'): Order
    {
        $order = Order::create([
            'store_id' => $store->id,
            'cs_id' => $cs->id,
            'courier_id' => $courier->id,
            'no_pesanan' => $noPesanan,
            'tanggal' => now()->toDateString(),
            'status_pesanan' => 'sedang_diproses',
            'status_gudang' => $statusGudang,
            'nama_penerima' => 'Penerima Test',
            'total_jual' => 100000,
            'total_hpp_snapshot' => 50000,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'qty' => 1,
            'scanned_qty' => 1,
            'harga_jual_per_pcs' => 100000,
            'subtotal' => 100000,
            'hpp_snapshot' => 50000,
        ]);

        return $order;
    }

    public function test_api_active_blocks_cs_manual_status_and_csv_but_allows_admin_override_with_audit_log(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $cs = User::factory()->create(['role' => 'cs']);
        $store = Store::create([
            'name' => 'Toko API',
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'is_active' => true,
        ]);
        $store->users()->attach($cs->id, ['role_context' => 'cs']);

        $courier = Courier::create(['official_name' => 'JNE', 'is_active' => true]);
        $product = Product::create([
            'sku' => 'SKU-API-1',
            'name' => 'Produk API',
            'hpp' => 50000,
            'harga_jual' => 100000,
            'stock_physical' => 10,
            'stock_reserved' => 1,
        ]);

        $order = $this->createOrderForStore($store, $cs, $courier, $product, 'ORD-API-001');

        // CS single status update blocked
        $this->actingAs($cs)
            ->post("/penjualan/{$order->id}/status", [
                'status' => 'pesanan_selesai',
                'reason' => 'Coba manual',
            ])
            ->assertSessionHasErrors('status');

        $this->assertSame('sedang_diproses', $order->fresh()->status_pesanan);

        // CS bulk status update blocked
        $this->actingAs($cs)
            ->post('/penjualan/ubah-status-massal-pilihan', [
                'order_ids' => [$order->id],
                'status' => 'pesanan_selesai',
            ])
            ->assertSessionHasErrors('status');

        // CS CSV bulk status preview blocked
        $csv = UploadedFile::fake()->createWithContent('status.csv', "no_pesanan,status_pesanan\nORD-API-001,pesanan_selesai\n");
        $this->actingAs($cs)
            ->postJson('/penjualan/ubah-status-massal/pratinjau', [
                'store_id' => $store->id,
                'file' => $csv,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('store_id');

        // Admin override without reason blocked
        $this->actingAs($admin)
            ->post("/penjualan/{$order->id}/status", [
                'status' => 'pesanan_selesai',
                'reason' => '',
            ])
            ->assertSessionHasErrors('reason');

        // Admin override with reason succeeds and is audited
        $this->actingAs($admin)
            ->post("/penjualan/{$order->id}/status", [
                'status' => 'pesanan_selesai',
                'reason' => 'Koreksi darurat API',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('pesanan_selesai', $order->fresh()->status_pesanan);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'admin_override_order_status',
            'table_name' => 'orders',
            'record_id' => $order->id,
            'reason' => 'Koreksi darurat API',
        ]);
    }

    public function test_hybrid_fallback_allows_cs_manual_status_update_with_audit_log(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $store = Store::create([
            'name' => 'Toko Hybrid',
            'platform' => 'tiktok',
            'sync_mode' => 'hybrid_fallback',
            'is_active' => true,
        ]);
        $store->users()->attach($cs->id, ['role_context' => 'cs']);

        $courier = Courier::create(['official_name' => 'J&T', 'is_active' => true]);
        $product = Product::create([
            'sku' => 'SKU-HYB-1',
            'name' => 'Produk Hybrid',
            'hpp' => 50000,
            'harga_jual' => 100000,
            'stock_physical' => 10,
            'stock_reserved' => 1,
        ]);

        $order = $this->createOrderForStore($store, $cs, $courier, $product, 'ORD-HYB-001');

        $this->actingAs($cs)
            ->post("/penjualan/{$order->id}/status", [
                'status' => 'pesanan_selesai',
                'reason' => 'Fallback manual CS',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('pesanan_selesai', $order->fresh()->status_pesanan);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $cs->id,
            'action' => 'hybrid_fallback_manual_status_update',
            'table_name' => 'orders',
            'record_id' => $order->id,
            'reason' => 'Fallback manual CS',
        ]);
    }

    public function test_warehouse_queue_restricts_manual_status_and_tracking_by_sync_mode(): void
    {
        $gudang = User::factory()->create(['role' => 'gudang']);
        $cs = User::factory()->create(['role' => 'cs']);
        $courier = Courier::create(['official_name' => 'SiCepat', 'is_active' => true]);
        $product = Product::create([
            'sku' => 'SKU-WH-1',
            'name' => 'Produk Gudang',
            'hpp' => 50000,
            'harga_jual' => 100000,
            'stock_physical' => 20,
            'stock_reserved' => 3,
        ]);

        $apiStore = Store::create(['name' => 'WH API', 'platform' => 'shopee', 'sync_mode' => 'api_active', 'is_active' => true]);
        $hybridStore = Store::create(['name' => 'WH Hybrid', 'platform' => 'tiktok', 'sync_mode' => 'hybrid_fallback', 'is_active' => true]);
        $manualStore = Store::create(['name' => 'WH Manual', 'platform' => 'shopee', 'sync_mode' => 'manual_only', 'is_active' => true]);

        $apiOrder = $this->createOrderForStore($apiStore, $cs, $courier, $product, 'WH-API-001', 'proses_packing');
        $hybridOrder = $this->createOrderForStore($hybridStore, $cs, $courier, $product, 'WH-HYB-001', 'proses_packing');
        $manualOrder = $this->createOrderForStore($manualStore, $cs, $courier, $product, 'WH-MAN-001', 'proses_packing');

        // api_active blocks manual tracking update
        $this->actingAs($gudang)
            ->postJson("/gudang/antrean/{$apiOrder->id}/resi", ['no_resi' => 'RESI-API-1'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('no_resi');

        // hybrid_fallback allows manual tracking update
        $this->actingAs($gudang)
            ->postJson("/gudang/antrean/{$hybridOrder->id}/resi", ['no_resi' => 'RESI-HYB-1'])
            ->assertOk()
            ->assertJsonPath('no_resi', 'RESI-HYB-1');

        // api_active & hybrid_fallback block completePacking (transition to diterima_kurir)
        $this->actingAs($gudang)
            ->post("/gudang/antrean/{$apiOrder->id}/selesai-packing", ['no_resi' => 'RESI-API-1'])
            ->assertSessionHasErrors('status_gudang');

        $this->actingAs($gudang)
            ->post("/gudang/antrean/{$hybridOrder->id}/selesai-packing", ['no_resi' => 'RESI-HYB-1'])
            ->assertSessionHasErrors('status_gudang');

        // manual_only allows completePacking without dual-mode restriction error
        $this->actingAs($gudang)
            ->post("/gudang/antrean/{$manualOrder->id}/selesai-packing", ['no_resi' => 'RESI-MAN-1'])
            ->assertSessionHasNoErrors();
    }
}
