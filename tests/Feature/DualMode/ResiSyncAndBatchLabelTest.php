<?php

namespace Tests\Feature\DualMode;

use App\Jobs\Marketplace\PollMarketplaceFallbackOrdersJob;
use App\Jobs\Marketplace\SyncMarketplaceOrderJob;
use App\Jobs\Marketplace\SyncMarketplaceTrackingJob;
use App\Models\Courier;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Marketplace\ShopeeConnector;
use App\Services\Marketplace\TikTokShopConnector;
use App\Services\OrderUpsertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResiSyncAndBatchLabelTest extends TestCase
{
    use RefreshDatabase;

    public function test_syncs_and_updates_no_resi_idempotently_via_order_and_tracking_jobs(): void
    {
        config([
            'marketplace.shopee.base_url' => 'https://partner.shopeemobile.com',
            'marketplace.shopee.partner_id' => '1001',
            'marketplace.shopee.partner_key' => 'secret',
        ]);

        $store = Store::create([
            'name' => 'Shopee Hybrid',
            'platform' => 'shopee',
            'sync_mode' => 'hybrid_fallback',
            'external_shop_id' => '888999',
            'is_active' => true,
            'credentials_encrypted' => [
                'access_token' => 'tok-123',
                'refresh_token' => 'ref-123',
            ],
        ]);

        $cs = User::factory()->create(['role' => 'cs']);
        $courier = Courier::create([
            'official_name' => 'JNE',
            'aliases' => ['jne'],
            'is_active' => true,
        ]);

        $order = Order::create([
            'store_id' => $store->id,
            'cs_id' => $cs->id,
            'courier_id' => $courier->id,
            'no_pesanan' => 'SP-RESI-001',
            'tanggal' => now('Asia/Jakarta')->toDateString(),
            'nama_penerima' => 'Budi',
            'no_resi' => null,
            'data_source' => 'api_sync',
            'marketplace_status' => 'READY_TO_SHIP',
            'status_gudang' => 'ready_to_ship',
            'status_pesanan' => 'sedang_diproses',
            'total_jual' => 50000,
            'total_hpp' => 25000,
        ]);

        Http::fake([
            'https://partner.shopeemobile.com/api/v2/order/get_order_detail*' => Http::response([
                'response' => [
                    'order_list' => [
                        [
                            'order_sn' => 'SP-RESI-001',
                            'order_status' => 'PROCESSED',
                            'tracking_no' => 'JP-123456789',
                        ],
                    ],
                ],
            ], 200),
            'https://partner.shopeemobile.com/api/v2/logistics/get_tracking_info*' => Http::response([
                'response' => [
                    'logistics_status' => 'LOGISTICS_REQUEST_CREATED',
                    'tracking_number' => 'JP-123456789',
                ],
            ], 200),
        ]);

        $job = new SyncMarketplaceOrderJob($store->id, 'SP-RESI-001');
        $job->handle(app(ShopeeConnector::class), app(TikTokShopConnector::class), app(OrderUpsertService::class));

        $order->refresh();
        $this->assertSame('JP-123456789', $order->no_resi);
        $this->assertSame('PROCESSED', $order->marketplace_status);

        $trackingJob = new SyncMarketplaceTrackingJob($store->id, 'SP-RESI-001');
        $trackingJob->handle(app(ShopeeConnector::class), app(TikTokShopConnector::class));

        $order->refresh();
        $this->assertSame('JP-123456789', $order->no_resi);
        $this->assertSame('LOGISTICS_REQUEST_CREATED', $order->marketplace_status);
    }

    public function test_polls_hybrid_fallback_stores_for_pending_no_resi_orders(): void
    {
        Bus::fake();
        $this->travelTo(now('Asia/Jakarta')->setTime(10, 0, 0));

        $store = Store::create([
            'name' => 'TikTok Hybrid',
            'platform' => 'tiktok',
            'sync_mode' => 'hybrid_fallback',
            'external_shop_id' => '777111',
            'is_active' => true,
            'last_synced_at' => now('Asia/Jakarta')->subHour(),
        ]);

        $cs = User::factory()->create(['role' => 'cs']);
        $courier = Courier::create([
            'official_name' => 'J&T',
            'aliases' => ['jnt'],
            'is_active' => true,
        ]);

        Order::create([
            'store_id' => $store->id,
            'cs_id' => $cs->id,
            'courier_id' => $courier->id,
            'no_pesanan' => 'TT-RESI-002',
            'tanggal' => now('Asia/Jakarta')->toDateString(),
            'nama_penerima' => 'Sari',
            'no_resi' => null,
            'data_source' => 'api_sync',
            'status_gudang' => 'menunggu_packing',
            'status_pesanan' => 'sedang_diproses',
            'last_updated_source' => 'manual_fallback_arrange',
            'total_jual' => 60000,
            'total_hpp' => 30000,
        ]);

        $job = new PollMarketplaceFallbackOrdersJob;
        $job->handle(app(AuditLogService::class));

        Bus::assertDispatched(SyncMarketplaceOrderJob::class, fn ($j) => $j->orderSn === 'TT-RESI-002');
        Bus::assertDispatched(SyncMarketplaceTrackingJob::class, fn ($j) => $j->orderSn === 'TT-RESI-002');
    }

    public function test_enforces_rbac_and_store_scope_on_sales_batch_label_pdf_download(): void
    {
        Storage::fake('local');

        $storeA = Store::create([
            'name' => 'Store A',
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'is_active' => true,
        ]);
        $storeB = Store::create([
            'name' => 'Store B',
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'is_active' => true,
        ]);

        $admin = User::factory()->create(['role' => 'admin']);
        $csA = User::factory()->create(['role' => 'cs']);
        $csA->stores()->attach($storeA->id, ['role_context' => 'cs']);
        $adsOp = User::factory()->create(['role' => 'operator_iklan']);

        $courier = Courier::create([
            'official_name' => 'SiCepat',
            'aliases' => ['sicepat'],
            'is_active' => true,
        ]);

        Storage::disk('local')->put('marketplace-labels/a.pdf', '%PDF-1.4 fake');
        Storage::disk('local')->put('marketplace-labels/b.pdf', '%PDF-1.4 fake');

        $orderA = Order::create([
            'store_id' => $storeA->id,
            'cs_id' => $csA->id,
            'courier_id' => $courier->id,
            'no_pesanan' => 'ORD-A-1',
            'tanggal' => now('Asia/Jakarta')->toDateString(),
            'nama_penerima' => 'Pembeli A',
            'shipping_label_path' => 'marketplace-labels/a.pdf',
            'data_source' => 'api_sync',
            'status_gudang' => 'ready_to_ship',
            'status_pesanan' => 'sedang_diproses',
            'total_jual' => 45000,
            'total_hpp' => 20000,
        ]);

        $orderB = Order::create([
            'store_id' => $storeB->id,
            'cs_id' => $csA->id,
            'courier_id' => $courier->id,
            'no_pesanan' => 'ORD-B-1',
            'tanggal' => now('Asia/Jakarta')->toDateString(),
            'nama_penerima' => 'Pembeli B',
            'shipping_label_path' => 'marketplace-labels/b.pdf',
            'data_source' => 'api_sync',
            'status_gudang' => 'ready_to_ship',
            'status_pesanan' => 'sedang_diproses',
            'total_jual' => 45000,
            'total_hpp' => 20000,
        ]);

        $tmpZip = tempnam(sys_get_temp_dir(), 'lblzip_');
        file_put_contents($tmpZip, 'PK-FAKE-ZIP');

        $mockService = \Mockery::mock(\App\Services\Marketplace\ShippingLabelService::class);
        $mockService->shouldReceive('createBatchLabelZip')
            ->twice()
            ->andReturnUsing(function () use ($tmpZip) {
                $copy = $tmpZip . '_' . uniqid();
                copy($tmpZip, $copy);
                return ['zip_path' => $copy, 'count' => 1, 'errors' => []];
            });
        $this->app->instance(\App\Services\Marketplace\ShippingLabelService::class, $mockService);

        $this->actingAs($csA)
            ->post('/penjualan/batch-label-pdf', ['order_ids' => [$orderA->id, $orderB->id]])
            ->assertForbidden();

        $this->actingAs($csA)
            ->post('/penjualan/batch-label-pdf', ['order_ids' => [$orderA->id]])
            ->assertOk();

        $this->actingAs($admin)
            ->post('/penjualan/batch-label-pdf', ['order_ids' => [$orderA->id]])
            ->assertOk();

        $this->actingAs($admin)
            ->post('/penjualan/batch-label-pdf', ['order_ids' => [$orderA->id, $orderB->id]])
            ->assertRedirect();

        $this->actingAs($adsOp)
            ->post('/penjualan/batch-label-pdf', ['order_ids' => [$orderA->id]])
            ->assertForbidden();

        $this->assertSame('ready_to_ship', $orderA->fresh()->status_gudang);
        $this->assertSame('ready_to_ship', $orderB->fresh()->status_gudang);
    }

    public function test_sync_marketplace_order_job_cancellation_releases_stock_locks_label_and_is_idempotent(): void
    {
        $store = Store::create([
            'name' => 'Toko Cancel Job',
            'platform' => 'shopee',
            'sync_mode' => 'hybrid_fallback',
            'is_active' => true,
        ]);
        $product = \App\Models\Product::create([
            'sku' => 'SKU-CANCEL-001',
            'name' => 'Produk Cancel Test',
            'harga_jual' => 50000,
            'hpp' => 25000,
            'stock_physical' => 10,
            'stock_reserved' => 2,
        ]);

        $cs = User::factory()->create(['role' => 'cs']);
        $order = Order::create([
            'store_id' => $store->id,
            'cs_id' => $cs->id,
            'tanggal' => now()->toDateString(),
            'no_pesanan' => 'SHP-CANCEL-JOB-001',
            'nama_penerima' => 'Budi',
            'status_pesanan' => 'sedang_diproses',
            'status_gudang' => 'menunggu_packing',
            'marketplace_status' => 'PROCESSED',
            'total_bayar' => 100000,
            'total_hpp' => 50000,
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'qty' => 2,
            'harga_jual_per_pcs' => 50000,
            'hpp_snapshot' => 25000,
            'subtotal' => 100000,
        ]);

        $shopee = \Mockery::mock(ShopeeConnector::class);
        $shopee->shouldReceive('getOrderDetail')
            ->twice()
            ->andReturn([
                'response' => [
                    'order_list' => [[
                        'order_status' => 'CANCELLED',
                        'tracking_no' => 'RESI-CANCEL-001',
                    ]],
                ],
            ]);
        $this->app->instance(ShopeeConnector::class, $shopee);

        $tiktok = \Mockery::mock(TikTokShopConnector::class);
        $this->app->instance(TikTokShopConnector::class, $tiktok);

        (new SyncMarketplaceOrderJob($store->id, $order->no_pesanan))->handle(
            $shopee,
            $tiktok,
            app(\App\Services\OrderUpsertService::class),
        );

        $order->refresh();
        $product->refresh();

        $this->assertSame('dibatalkan', $order->status_pesanan);
        $this->assertSame('archived', $order->status_gudang);
        $this->assertSame('CANCELLED', $order->marketplace_status);
        $this->assertSame(10, $product->stock_physical);
        $this->assertSame(0, $product->stock_reserved);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'order.webhook_cancelled',
            'table_name' => 'orders',
            'record_id' => $order->id,
        ]);

        $this->expectException(\RuntimeException::class);
        try {
            app(\App\Services\Marketplace\ShippingLabelService::class)->ensureLabelPdf($order);
        } finally {
            // Replay job + centralized handler must not double-release stock
            (new SyncMarketplaceOrderJob($store->id, $order->no_pesanan))->handle(
                $shopee,
                $tiktok,
                app(\App\Services\OrderUpsertService::class),
            );
            app(\App\Services\OrderUpsertService::class)->handleMarketplaceCancellation($order, ['marketplace_status' => 'CANCELLED'], 0, 'api_webhook');

            $this->assertSame(0, $product->fresh()->stock_reserved);
            $this->assertSame(10, $product->fresh()->stock_physical);
        }
    }

    public function test_bulk_print_supports_80mm_tracks_count_requires_reprint_confirm_and_enforces_guards(): void
    {
        Storage::fake('local');

        $admin = User::factory()->create(['role' => 'admin']);
        $storeA = Store::create([
            'name' => 'Toko A',
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'api_channel' => 'shopee',
            'is_active' => true,
        ]);
        $storeB = Store::create([
            'name' => 'Toko B',
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'api_channel' => 'shopee',
            'is_active' => true,
        ]);
        $courierA = Courier::create(['official_name' => 'JNE', 'is_active' => true]);
        $courierB = Courier::create(['official_name' => 'J&T', 'is_active' => true]);
        $product = \App\Models\Product::create([
            'sku' => 'SKU-80MM-01',
            'name' => 'Produk 80mm',
            'hpp' => 10000,
            'harga_jual' => 20000,
            'stock_physical' => 20,
            'stock_reserved' => 2,
            'is_active' => true,
        ]);

        $order1 = Order::create([
            'store_id' => $storeA->id,
            'courier_id' => $courierA->id,
            'cs_id' => $admin->id,
            'no_pesanan' => 'SP-80MM-001',
            'tanggal' => now()->toDateString(),
            'nama_penerima' => 'Budi',
            'status_pesanan' => 'sedang_diproses',
            'status_gudang' => 'waiting_picking',
            'label_print_count' => 0,
            'label_locked' => false,
            'total_jual' => 20000,
            'total_hpp' => 10000,
        ]);
        $orderLocked = Order::create([
            'store_id' => $storeA->id,
            'courier_id' => $courierA->id,
            'cs_id' => $admin->id,
            'no_pesanan' => 'SP-LOCKED-002',
            'tanggal' => now()->toDateString(),
            'nama_penerima' => 'Ani',
            'status_pesanan' => 'sedang_diproses',
            'status_gudang' => 'waiting_picking',
            'label_locked' => true,
            'total_jual' => 20000,
            'total_hpp' => 10000,
        ]);
        $orderOtherStore = Order::create([
            'store_id' => $storeB->id,
            'courier_id' => $courierA->id,
            'cs_id' => $admin->id,
            'no_pesanan' => 'SP-OTHER-STORE',
            'tanggal' => now()->toDateString(),
            'nama_penerima' => 'Cici',
            'status_pesanan' => 'sedang_diproses',
            'total_jual' => 20000,
            'total_hpp' => 10000,
        ]);
        $orderOtherCourier = Order::create([
            'store_id' => $storeA->id,
            'courier_id' => $courierB->id,
            'cs_id' => $admin->id,
            'no_pesanan' => 'SP-OTHER-COURIER',
            'tanggal' => now()->toDateString(),
            'nama_penerima' => 'Dedi',
            'status_pesanan' => 'sedang_diproses',
            'total_jual' => 20000,
            'total_hpp' => 10000,
        ]);

        Storage::disk('local')->put("marketplace-labels/{$storeA->id}/SP-80MM-001.pdf", '%PDF-1.4 fake-80mm');
        Storage::disk('local')->put("marketplace-labels/{$storeA->id}/SP-LOCKED-002.pdf", '%PDF-1.4 fake-locked');

        $zipDummy = tempnam(sys_get_temp_dir(), 'zip-test-');
        file_put_contents($zipDummy, 'PK-DUMMY-ZIP');

        $this->mock(\App\Services\Marketplace\ShippingLabelService::class, function ($mock) use ($order1, $zipDummy) {
            $mock->shouldReceive('createBatchLabelZip')
                ->andReturnUsing(function ($orders, $paperSize = '100x150', $thermalMode = false) use ($order1, $zipDummy) {
                    $hasUnlocked = $orders->contains(fn ($o) => (int) $o->id === (int) $order1->id && ! $o->label_locked);
                    if (! $hasUnlocked) {
                        return [
                            'zip_path' => $zipDummy . '-empty',
                            'count' => 0,
                            'printed_order_ids' => [],
                            'paper_size' => $paperSize,
                            'thermal_mode' => $thermalMode,
                            'errors' => ['SP-LOCKED-002' => 'label dikunci'],
                        ];
                    }

                    $copy = tempnam(sys_get_temp_dir(), 'zip-copy-');
                    copy($zipDummy, $copy);

                    return [
                        'zip_path' => $copy,
                        'count' => 1,
                        'printed_order_ids' => [$order1->id],
                        'paper_size' => $paperSize,
                        'thermal_mode' => $thermalMode,
                        'errors' => [],
                    ];
                });
        });

        // 1. Cross-store rejected
        $this->actingAs($admin)->postJson(route('sales.batch-label-pdf'), [
            'order_ids' => [$order1->id, $orderOtherStore->id],
            'paper_size' => '80mm',
        ])->assertStatus(422);

        // 2. Cross-courier rejected
        $this->actingAs($admin)->postJson(route('sales.batch-label-pdf'), [
            'order_ids' => [$order1->id, $orderOtherCourier->id],
            'paper_size' => '80mm',
        ])->assertStatus(422);

        // 3. Max 100 orders enforced
        $this->actingAs($admin)->postJson(route('sales.batch-label-pdf'), [
            'order_ids' => range(1, 101),
            'paper_size' => '80mm',
        ])->assertStatus(422);

        // 4. Locked-only order fails without mutating count
        $this->actingAs($admin)->postJson(route('sales.batch-label-pdf'), [
            'order_ids' => [$orderLocked->id],
            'paper_size' => '80mm',
        ])->assertStatus(422);
        $this->assertSame(0, (int) $orderLocked->fresh()->label_print_count);

        // 5. Successful 80mm thermal print increments label_print_count & logs audit_logs without mutating stock/status_gudang
        $this->actingAs($admin)->postJson(route('sales.batch-label-pdf'), [
            'order_ids' => [$order1->id],
            'paper_size' => '80mm',
            'thermal_mode' => true,
        ])->assertOk();

        $order1->refresh();
        $this->assertSame(1, (int) $order1->label_print_count);
        $this->assertNotNull($order1->label_last_printed_at);
        $this->assertSame('waiting_picking', $order1->status_gudang);
        $this->assertSame(20, $product->fresh()->stock_physical);
        $this->assertSame(2, $product->fresh()->stock_reserved);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'bulk_print_shipping_labels',
            'table_name' => 'orders',
            'record_id' => $storeA->id,
        ]);

        // 6. Reprint without allow_reprint returns 409 confirmation
        $this->actingAs($admin)->postJson(route('sales.batch-label-pdf'), [
            'order_ids' => [$order1->id],
            'paper_size' => '80mm',
            'thermal_mode' => true,
            'allow_reprint' => false,
        ])->assertStatus(409)->assertJson([
            'requires_reprint_confirmation' => true,
        ]);
        $this->assertSame(1, (int) $order1->fresh()->label_print_count);

        // 7. Reprint with allow_reprint=true succeeds and increments to 2
        $this->actingAs($admin)->postJson(route('sales.batch-label-pdf'), [
            'order_ids' => [$order1->id],
            'paper_size' => '80mm',
            'thermal_mode' => true,
            'allow_reprint' => true,
        ])->assertOk();
        $this->assertSame(2, (int) $order1->fresh()->label_print_count);
    }

    public function test_single_label_print_succeeds_tracks_history_and_rejects_locked_orders(): void
    {
        Storage::fake('local');

        $admin = User::factory()->create(['role' => 'admin']);
        $cs = User::factory()->create(['role' => 'cs']);
        $store = Store::create([
            'name' => 'Toko Satuan',
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'api_channel' => 'shopee',
            'is_active' => true,
        ]);
        $otherStore = Store::create([
            'name' => 'Toko Lain',
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'api_channel' => 'shopee',
            'is_active' => true,
        ]);
        $cs->stores()->attach($store->id, ['role_context' => 'cs']);

        $courier = Courier::create(['official_name' => 'JNE', 'is_active' => true]);
        $product = \App\Models\Product::create([
            'sku' => 'SKU-SINGLE-01',
            'name' => 'Produk Satuan',
            'hpp' => 10000,
            'harga_jual' => 25000,
            'stock_physical' => 15,
            'stock_reserved' => 1,
            'is_active' => true,
        ]);

        $order = Order::create([
            'store_id' => $store->id,
            'courier_id' => $courier->id,
            'cs_id' => $cs->id,
            'no_pesanan' => 'SP-SINGLE-001',
            'tanggal' => now()->toDateString(),
            'nama_penerima' => 'Eko',
            'status_pesanan' => 'perlu_diproses',
            'status_gudang' => 'waiting_picking',
            'label_print_count' => 0,
            'label_locked' => false,
            'total_jual' => 25000,
            'total_hpp' => 10000,
        ]);
        $lockedOrder = Order::create([
            'store_id' => $store->id,
            'courier_id' => $courier->id,
            'cs_id' => $cs->id,
            'no_pesanan' => 'SP-SINGLE-LOCKED',
            'tanggal' => now()->toDateString(),
            'nama_penerima' => 'Fani',
            'status_pesanan' => 'dibatalkan',
            'label_locked' => true,
            'total_jual' => 25000,
            'total_hpp' => 10000,
        ]);
        $otherStoreOrder = Order::create([
            'store_id' => $otherStore->id,
            'courier_id' => $courier->id,
            'cs_id' => $admin->id,
            'no_pesanan' => 'SP-SINGLE-OTHER',
            'tanggal' => now()->toDateString(),
            'nama_penerima' => 'Gina',
            'status_pesanan' => 'sedang_diproses',
            'total_jual' => 25000,
            'total_hpp' => 10000,
        ]);

        Storage::disk('local')->put("marketplace-labels/{$store->id}/SP-SINGLE-001.pdf", '%PDF-1.4 single-label');

        // 1. CS cannot print order from unauthorized store
        $this->actingAs($cs)
            ->getJson(route('sales.orders.label-pdf', $otherStoreOrder))
            ->assertForbidden();

        // 2. Locked/cancelled order is rejected (422) without mutating print count
        $this->actingAs($cs)
            ->getJson(route('sales.orders.label-pdf', $lockedOrder))
            ->assertStatus(422);
        $this->assertSame(0, (int) $lockedOrder->fresh()->label_print_count);

        // 3. Valid single print succeeds, increments count, logs audit, and preserves stock & status_gudang
        $this->actingAs($cs)
            ->get(route('sales.orders.label-pdf', $order))
            ->assertOk();

        $order->refresh();
        $this->assertSame(1, (int) $order->label_print_count);
        $this->assertNotNull($order->label_last_printed_at);
        $this->assertSame('waiting_picking', $order->status_gudang);
        $this->assertSame(15, $product->fresh()->stock_physical);
        $this->assertSame(1, $product->fresh()->stock_reserved);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'print_shipping_label',
            'table_name' => 'orders',
            'record_id' => $order->id,
        ]);
    }
}
