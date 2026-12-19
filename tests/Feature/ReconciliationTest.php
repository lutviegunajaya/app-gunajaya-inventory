<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\Order;
use App\Models\Reconciliation;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_upload_reconciliation_csv_and_match_statuses(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'must_change_password' => false]);
        $cs = User::factory()->create(['role' => 'cs', 'is_active' => true, 'must_change_password' => false]);
        $store = Store::create(['name' => 'Arshad Motor', 'platform' => 'shopee', 'is_active' => true]);
        $courier = Courier::create(['official_name' => 'JNE', 'aliases' => ['jne'], 'pickup_sessions' => ['12:00'], 'ready_before_minutes' => 60, 'is_active' => true]);

        // Order 1: Cocok (339.000 * 0.775 = 262.725)
        Order::create([
            'store_id' => $store->id,
            'cs_id' => $cs->id,
            'no_pesanan' => '2412160001',
            'tanggal' => '2026-12-16',
            'nama_penerima' => 'Budi',
            'courier_id' => $courier->id,
            'warehouse_status' => 'diterima_kurir',
            'status_pesanan' => 'pesanan_selesai',
            'pickup_session' => '12:00',
            'total_jual' => 339000,
            'total_hpp' => 150000,
            'platform_fee_pct_snapshot' => 22.50,
            'platform_fee_amount' => 76275,
            'marketplace_fixed_fee_snapshot' => 1250,
            'refund_fixed_fee_snapshot' => true,
            'packing_fee_snapshot' => 600,
            'ad_benchmark_pct_snapshot' => 11.00,
            'return_benchmark_pct_snapshot' => 9.00,
            'target_margin_pct_snapshot' => 13.00,
            'net_profit' => 100000,
            'margin_pct' => 29.50,
        ]);

        // Order 2: Selisih (119.000 * 0.775 = 92.225, reported 88.650 -> diff -3.575)
        Order::create([
            'store_id' => $store->id,
            'cs_id' => $cs->id,
            'no_pesanan' => '5810099221',
            'tanggal' => '2026-12-16',
            'nama_penerima' => 'Ani',
            'courier_id' => $courier->id,
            'warehouse_status' => 'diterima_kurir',
            'status_pesanan' => 'pesanan_selesai',
            'pickup_session' => '12:00',
            'total_jual' => 119000,
            'total_hpp' => 50000,
            'platform_fee_pct_snapshot' => 22.50,
            'platform_fee_amount' => 26775,
            'marketplace_fixed_fee_snapshot' => 1250,
            'refund_fixed_fee_snapshot' => true,
            'packing_fee_snapshot' => 600,
            'ad_benchmark_pct_snapshot' => 11.00,
            'return_benchmark_pct_snapshot' => 9.00,
            'target_margin_pct_snapshot' => 13.00,
            'net_profit' => 30000,
            'margin_pct' => 25.21,
        ]);

        // Order 3: Ditahan (Retur)
        $order3 = Order::create([
            'store_id' => $store->id,
            'cs_id' => $cs->id,
            'no_pesanan' => '2412160820',
            'tanggal' => '2026-12-16',
            'nama_penerima' => 'Cici',
            'courier_id' => $courier->id,
            'warehouse_status' => 'diterima_kurir',
            'status_pesanan' => 'retur',
            'pickup_session' => '12:00',
            'total_jual' => 70000,
            'total_hpp' => 30000,
            'platform_fee_pct_snapshot' => 22.50,
            'platform_fee_amount' => 15750,
            'marketplace_fixed_fee_snapshot' => 1250,
            'refund_fixed_fee_snapshot' => true,
            'packing_fee_snapshot' => 600,
            'ad_benchmark_pct_snapshot' => 11.00,
            'return_benchmark_pct_snapshot' => 9.00,
            'target_margin_pct_snapshot' => 13.00,
            'net_profit' => 10000,
            'margin_pct' => 14.29,
        ]);

        $csvContent = implode("\n", [
            'no_pesanan,cair_di_laporan',
            '2412160001,262725',
            '5810099221,88650',
            '2412160820,0',
            '2412160999,51300',
        ]);

        $file = UploadedFile::fake()->createWithContent('laporan-shopee.csv', $csvContent);

        $response = $this->actingAs($admin)->postJson('/rekonsiliasi/unggah', [
            'platform' => 'shopee',
            'file' => $file,
        ]);

        $response->assertStatus(202)
            ->assertJsonStructure(['data_transfer_id', 'status']);

        $transfer = \App\Models\DataTransfer::query()->findOrFail($response->json('data_transfer_id'));
        $result = $transfer->meta['result'] ?? [];
        $this->assertSame(4, $result['summary']['total_rows'] ?? null);
        $this->assertSame(1, $result['summary']['matched_count'] ?? null);
        $this->assertSame(1, $result['summary']['mismatch_count'] ?? null);
        $this->assertSame(1, $result['summary']['held_return_count'] ?? null);
        $this->assertSame(1, $result['summary']['missing_in_app_count'] ?? null);

        $payload = $result;

        $saveResponse = $this->actingAs($admin)->post('/rekonsiliasi/simpan', $payload);
        $saveResponse->assertRedirect();

        $this->assertDatabaseHas('reconciliations', [
            'filename' => 'laporan-shopee.csv',
            'total_rows' => 4,
            'matched_count' => 1,
        ]);
        $this->assertDatabaseCount('reconciliation_items', 4);
    }
}
