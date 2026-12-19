<?php

namespace Tests\Feature\Warehouse;

use App\Models\Courier;
use App\Models\HandoverLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HandoverTest extends TestCase
{
    use RefreshDatabase;

    private function seedHandoverScenario(): array
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $gudang = User::factory()->create(['role' => 'gudang', 'must_change_password' => false]);
        $store = Store::create(['name' => 'Arshad Motor', 'platform' => 'shopee', 'is_active' => true]);

        $spx = Courier::create([
            'official_name' => 'SPX',
            'aliases' => ['Shopee Express'],
            'pickup_sessions' => ['12:00', '16:00'],
            'ready_before_minutes' => 60,
            'is_active' => true,
        ]);

        $jnt = Courier::create([
            'official_name' => 'J&T',
            'aliases' => ['JNT'],
            'pickup_sessions' => ['12:00'],
            'ready_before_minutes' => 60,
            'is_active' => true,
        ]);

        $product = Product::create([
            'sku' => 'SKU-HANDOVER-1',
            'name' => 'Kampas Rem',
            'category' => 'Sparepart',
            'barcode' => '8991234567890',
            'hpp' => 15000,
            'stock_physical' => 10,
            'stock_reserved' => 3,
            'stock_min' => 2,
            'unit' => 'pcs',
            'is_active' => true,
        ]);

        $orderReady = Order::create([
            'store_id' => $store->id,
            'cs_id' => $admin->id,
            'no_pesanan' => '2412160688',
            'tanggal' => now()->toDateString(),
            'nama_penerima' => 'Budi',
            'courier_id' => $spx->id,
            'no_resi' => 'SPXID04412401',
            'status_gudang' => 'proses_packing',
            'status_pesanan' => 'sedang_diproses',
            'pickup_session' => '16:00',
            'total_jual' => 50000,
            'total_hpp' => 45000,
            'platform_fee_pct_snapshot' => 22.5,
            'platform_fee_amount' => 11250,
            'marketplace_fixed_fee_snapshot' => 1250,
            'refund_fixed_fee_snapshot' => true,
            'packing_fee_snapshot' => 600,
            'ad_benchmark_pct_snapshot' => 11,
            'return_benchmark_pct_snapshot' => 9,
            'target_margin_pct_snapshot' => 13,
            'net_profit' => 5000,
            'margin_pct' => 10,
        ]);

        OrderItem::create([
            'order_id' => $orderReady->id,
            'product_id' => $product->id,
            'qty' => 3,
            'harga_jual_per_pcs' => 16667,
            'hpp_snapshot' => 15000,
            'subtotal' => 50000,
            'scanned_qty' => 3,
        ]);

        return compact('admin', 'gudang', 'store', 'spx', 'jnt', 'product', 'orderReady');
    }

    public function test_gudang_can_validate_scan_and_process_bulk_handover_deducting_stock(): void
    {
        $data = $this->seedHandoverScenario();

        $scanResponse = $this->actingAs($data['gudang'])
            ->postJson('/gudang/serah-terima/validasi-scan', [
                'query' => '2401', // 4 digit terakhir resi
                'courier_id' => $data['spx']->id,
                'session' => '16:00',
            ]);

        $scanResponse->assertOk()->assertJsonPath('status', 'ready');

        $storeResponse = $this->actingAs($data['gudang'])
            ->post('/gudang/serah-terima', [
                'order_ids' => [$data['orderReady']->id],
                'courier_id' => $data['spx']->id,
                'pickup_session' => '16:00',
                'method' => 'scan',
            ]);

        $storeResponse->assertSessionHasNoErrors();

        $data['product']->refresh();
        $data['orderReady']->refresh();

        $this->assertSame(7, $data['product']->stock_physical);
        $this->assertSame(0, $data['product']->stock_reserved);
        $this->assertSame('diterima_kurir', $data['orderReady']->status_gudang);
        $this->assertSame('sedang_dikirim', $data['orderReady']->status_pesanan);

        $this->assertDatabaseHas('handover_logs', [
            'order_id' => $data['orderReady']->id,
            'courier_id' => $data['spx']->id,
            'method' => 'scan',
            'user_id' => $data['gudang']->id,
        ]);
    }

    public function test_admin_can_cancel_handover_and_restore_stock_while_gudang_is_forbidden(): void
    {
        $data = $this->seedHandoverScenario();

        $this->actingAs($data['gudang'])->post('/gudang/serah-terima', [
            'order_ids' => [$data['orderReady']->id],
            'courier_id' => $data['spx']->id,
            'pickup_session' => '16:00',
            'method' => 'scan',
        ]);

        $handoverLog = HandoverLog::firstOrFail();

        // Gudang ditolak (403)
        $this->actingAs($data['gudang'])
            ->post("/laporan/riwayat-serah-terima/{$handoverLog->id}/batalkan", [
                'reason' => 'Paket tertinggal',
            ])
            ->assertForbidden();

        // Admin berhasil membatalkan & stok kembali
        $this->actingAs($data['admin'])
            ->post("/laporan/riwayat-serah-terima/{$handoverLog->id}/batalkan", [
                'reason' => 'Paket tertinggal, belum dibawa kurir',
            ])
            ->assertSessionHasNoErrors();

        $data['product']->refresh();
        $data['orderReady']->refresh();
        $handoverLog->refresh();

        $this->assertSame(10, $data['product']->stock_physical);
        $this->assertSame(3, $data['product']->stock_reserved);
        $this->assertSame('proses_packing', $data['orderReady']->status_gudang);
        $this->assertSame('sedang_diproses', $data['orderReady']->status_pesanan);
        $this->assertNotNull($handoverLog->cancelled_at);
    }

    public function test_admin_cannot_cancel_handover_if_order_is_already_completed(): void
    {
        $data = $this->seedHandoverScenario();

        $this->actingAs($data['gudang'])->post('/gudang/serah-terima', [
            'order_ids' => [$data['orderReady']->id],
            'courier_id' => $data['spx']->id,
            'pickup_session' => '16:00',
            'method' => 'scan',
        ]);

        $data['orderReady']->update(['status_pesanan' => 'pesanan_selesai']);
        $handoverLog = HandoverLog::firstOrFail();

        $this->actingAs($data['admin'])
            ->post("/laporan/riwayat-serah-terima/{$handoverLog->id}/batalkan", [
                'reason' => 'Coba batal',
            ])
            ->assertSessionHasErrors('cancel');
    }
}
