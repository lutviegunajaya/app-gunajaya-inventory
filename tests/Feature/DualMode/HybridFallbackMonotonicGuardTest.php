<?php

namespace Tests\Feature\DualMode;

use App\Jobs\Marketplace\SyncMarketplaceOrderJob;
use App\Jobs\Marketplace\SyncMarketplaceTrackingJob;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Services\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HybridFallbackMonotonicGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_hybrid_fallback_blocks_late_webhook_from_downgrading_manual_fallback_arrange_and_logs_conflict(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $store = Store::create([
            'name' => 'Shopee Hybrid',
            'platform' => 'shopee',
            'sync_mode' => 'hybrid_fallback',
            'allow_api_arrange_shipment' => false,
            'is_active' => true,
            'shop_id' => '998877',
            'api_access_token' => 'token-123',
            'api_token_expires_at' => now()->addDays(7),
        ]);

        $order = Order::create([
            'store_id' => $store->id,
            'no_pesanan' => 'SP-MONOTONIC-001',
            'data_source' => 'api_webhook',
            'marketplace_status' => 'READY_TO_SHIP',
            'status_pesanan' => 'perlu_diproses',
            'status_gudang' => 'archived',
            'tanggal' => now()->toDateString(),
            'nama_penerima' => 'Budi',
            'total_harga_jual' => 100000,
            'total_hpp' => 50000,
            'total_qty' => 1,
            'cs_id' => $cs->id,
        ]);

        app(SalesService::class)->updateOrderStatus($order, 'sedang_diproses', 'Atur pengiriman manual', $cs);
        $order->refresh();
        $this->assertSame('sedang_diproses', $order->status_pesanan);
        $this->assertSame('manual_fallback_arrange', $order->last_updated_source);

        Http::fake([
            '*' => Http::response([
                'response' => [
                    'order_list' => [[
                        'order_sn' => 'SP-MONOTONIC-001',
                        'order_status' => 'READY_TO_SHIP',
                        'tracking_no' => 'RESI-LAMA',
                    ]],
                ],
            ], 200),
        ]);

        SyncMarketplaceOrderJob::dispatchSync($store->id, 'SP-MONOTONIC-001');

        $order->refresh();
        $this->assertSame('sedang_diproses', $order->status_pesanan);
        $this->assertNull($order->no_resi);

        $conflictLog = AuditLog::query()
            ->where('action', 'sync_conflict_ignored')
            ->where('table_name', 'orders')
            ->where('record_id', $order->id)
            ->first();
        $this->assertNotNull($conflictLog);
    }

    public function test_hybrid_fallback_blocks_terminal_status_pesanan_selesai_from_being_overwritten_by_polling(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $store = Store::create([
            'name' => 'Shopee Hybrid Terminal',
            'platform' => 'shopee',
            'sync_mode' => 'hybrid_fallback',
            'is_active' => true,
            'shop_id' => '998878',
            'api_access_token' => 'token-123',
            'api_token_expires_at' => now()->addDays(7),
        ]);

        $order = Order::create([
            'store_id' => $store->id,
            'no_pesanan' => 'SP-TERMINAL-001',
            'data_source' => 'api_webhook',
            'marketplace_status' => 'COMPLETED',
            'status_pesanan' => 'pesanan_selesai',
            'status_gudang' => 'diterima_kurir',
            'tanggal' => now()->toDateString(),
            'no_resi' => 'RESI-FINAL-123',
            'nama_penerima' => 'Siti',
            'total_harga_jual' => 150000,
            'total_hpp' => 80000,
            'total_qty' => 1,
            'cs_id' => $cs->id,
        ]);

        Http::fake([
            '*' => Http::response([
                'response' => [
                    'tracking_number' => 'RESI-BEDA-999',
                    'logistics_status' => 'LOGISTICS_REQUEST_CREATED',
                ],
            ], 200),
        ]);

        SyncMarketplaceTrackingJob::dispatchSync($store->id, 'SP-TERMINAL-001');

        $order->refresh();
        $this->assertSame('pesanan_selesai', $order->status_pesanan);
        $this->assertSame('RESI-FINAL-123', $order->no_resi);

        $conflictLog = AuditLog::query()
            ->where('action', 'sync_conflict_ignored')
            ->where('record_id', $order->id)
            ->first();
        $this->assertNotNull($conflictLog);
    }

    public function test_hybrid_fallback_allows_forward_progression_and_cancellation_idempotently(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $store = Store::create([
            'name' => 'Shopee Hybrid Forward',
            'platform' => 'shopee',
            'sync_mode' => 'hybrid_fallback',
            'allow_api_arrange_shipment' => false,
            'is_active' => true,
            'shop_id' => '998879',
            'api_access_token' => 'token-123',
            'api_token_expires_at' => now()->addDays(7),
        ]);

        $order = Order::create([
            'store_id' => $store->id,
            'no_pesanan' => 'SP-FORWARD-001',
            'data_source' => 'api_webhook',
            'marketplace_status' => 'READY_TO_SHIP',
            'status_pesanan' => 'perlu_diproses',
            'status_gudang' => 'archived',
            'tanggal' => now()->toDateString(),
            'nama_penerima' => 'Andi',
            'total_harga_jual' => 120000,
            'total_hpp' => 60000,
            'total_qty' => 1,
            'cs_id' => $cs->id,
        ]);

        app(SalesService::class)->updateOrderStatus($order, 'sedang_diproses', 'Manual arrange', $cs);

        Http::fake([
            '*' => Http::response([
                'response' => [
                    'order_list' => [[
                        'order_sn' => 'SP-FORWARD-001',
                        'order_status' => 'SHIPPED',
                        'tracking_no' => 'RESI-MAJU-001',
                    ]],
                ],
            ], 200),
        ]);

        SyncMarketplaceOrderJob::dispatchSync($store->id, 'SP-FORWARD-001');

        $order->refresh();
        $this->assertSame('sedang_dikirim', $order->status_pesanan);
        $this->assertSame('RESI-MAJU-001', $order->no_resi);
        $this->assertSame('api', $order->last_updated_source);
    }
}
