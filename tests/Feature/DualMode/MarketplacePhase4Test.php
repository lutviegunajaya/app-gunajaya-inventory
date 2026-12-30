<?php

namespace Tests\Feature\DualMode;

use App\Models\Courier;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\BulkOrderService;
use App\Services\OrderUpsertService;
use App\Services\ReconciliationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarketplacePhase4Test extends TestCase
{
    use RefreshDatabase;

    public function test_escrow_reconciliation_records_diff_without_mutating_internal_profit_or_snapshot(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $store = Store::create([
            'name' => 'Toko Shopee Escrow',
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'is_active' => true,
        ]);
        $courier = Courier::create([
            'official_name' => 'SPX Express',
            'is_active' => true,
        ]);

        $order = Order::create([
            'store_id' => $store->id,
            'courier_id' => $courier->id,
            'cs_id' => $admin->id,
            'tanggal' => now()->toDateString(),
            'no_pesanan' => 'ESCROW-ORD-001',
            'nama_penerima' => 'Budi',
            'status_pesanan' => 'selesai',
            'status_gudang' => 'diserahkan',
            'total_jual' => 100000,
            'platform_fee_pct_snapshot' => 20.0,
            'platform_fee_amount' => 20000,
            'laba_bersih' => 35000,
            'margin_pct' => 35.0,
            'hpp_snapshot' => 45000,
        ]);

        /** @var ReconciliationService $reconciliationService */
        $reconciliationService = app(ReconciliationService::class);
        $reconciliationService->recordOrderEscrow(
            order: $order,
            escrowPayoutActual: 78500,
            escrowGross: 100000,
            escrowFees: 21500
        );

        $order->refresh();

        // Estimated payout = 100000 - 20000 = 80000; actual = 78500 -> diff = -1500
        $this->assertSame(100000.0, (float) $order->escrow_gross);
        $this->assertSame(21500.0, (float) $order->escrow_fees);
        $this->assertSame(78500.0, (float) $order->escrow_payout_actual);
        $this->assertSame(-1500.0, (float) $order->escrow_diff_amount);
        $this->assertNotNull($order->escrow_reconciled_at);

        // Internal profit & snapshot MUST remain untouched
        $this->assertSame(100000.0, (float) $order->total_jual);
        $this->assertSame(35.0, (float) $order->margin_pct);
        $this->assertSame(20000.0, (float) $order->platform_fee_amount);

        // Admin reconciliation page renders without error
        $this->actingAs($admin)
            ->get(route('admin.reconciliation.index'))
            ->assertOk();
    }

    public function test_shopee_and_tiktok_export_column_mapping_validates_per_row_and_respects_unique_key_and_field_lock(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $store = Store::create([
            'name' => 'Toko Mapping',
            'platform' => 'shopee',
            'sync_mode' => 'manual_only',
            'is_active' => true,
        ]);

        $courier = Courier::create([
            'official_name' => 'SPX Express',
            'aliases' => ['SPX Express', 'Shopee Express'],
            'is_active' => true,
        ]);

        $product = Product::create([
            'sku' => 'SKU-MAP-01',
            'name' => 'Produk Map',
            'hpp' => 50000,
            'stock_physical' => 20,
            'stock_reserved' => 0,
            'is_active' => true,
        ]);

        /** @var BulkOrderService $bulkService */
        $bulkService = app(BulkOrderService::class);

        $validation = $bulkService->validateRows($store, [
            // Valid Shopee export row
            [
                'no_pesanan' => 'SHP-1001',
                'nomor_referensi_sku' => 'SKU-MAP-01',
                'jumlah' => '2',
                'harga_setelah_diskon' => 'Rp 120.000',
                'nama_penerima' => 'Budi',
                'opsi_pengiriman' => 'SPX Express',
                'no_resi' => 'SPX1001',
                'catatan_dari_pembeli' => 'Cepat ya',
            ],
            // Valid TikTok export row
            [
                'order_id' => 'TT-2001',
                'seller_sku' => 'SKU-MAP-01',
                'quantity' => '1',
                'sku_subtotal_after_discount' => '95000',
                'recipient' => 'Sari',
                'shipping_provider_name' => 'SPX Express',
                'tracking_id' => 'TT2001',
                'buyer_message' => '',
            ],
            // Invalid row (missing SKU)
            [
                'order_id' => 'TT-BAD-01',
                'seller_sku' => 'SKU-UNKNOWN',
                'quantity' => '1',
                'sku_subtotal_after_discount' => '95000',
                'recipient' => 'Andi',
                'shipping_provider_name' => 'SPX Express',
                'tracking_id' => '',
            ],
        ]);

        $this->assertSame(3, $validation['total_rows']);
        $this->assertSame(2, $validation['valid_rows']);
        $this->assertSame(1, $validation['failed_rows']);
        $this->assertTrue($validation['rows'][0]['is_valid']);
        $this->assertTrue($validation['rows'][1]['is_valid']);
        $this->assertFalse($validation['rows'][2]['is_valid']);
        $this->assertStringContainsString('tidak ditemukan', (string) $validation['rows'][2]['error']);

        // Upsert respects (store_id, no_pesanan) & field lock
        /** @var OrderUpsertService $upsert */
        $upsert = app(OrderUpsertService::class);
        $created = $upsert->upsertOrder(
            data: [
                'store_id' => $store->id,
                'no_pesanan' => 'SHP-1001',
                'nama_penerima' => 'Budi',
                'courier_id' => $courier->id,
                'no_resi' => 'SPX1001',
                'data_source' => 'csv_import',
                'items' => [
                    ['product_id' => $product->id, 'qty' => 2, 'harga_jual_per_pcs' => 120000],
                ],
                'locked_fields' => ['nama_penerima', 'harga_jual'],
            ],
            actorId: $admin->id
        );

        $replayed = $upsert->upsertOrder(
            data: [
                'store_id' => $store->id,
                'no_pesanan' => 'SHP-1001',
                'nama_penerima' => 'Nama Diubah',
                'marketplace_status' => 'READY_TO_SHIP',
                'data_source' => 'api_sync',
            ],
            actorId: $admin->id
        );

        $this->assertSame($created->id, $replayed->id);
        $this->assertSame('Budi', $replayed->nama_penerima);
        $this->assertSame(1, Order::withoutGlobalScope('store')->where('store_id', $store->id)->where('no_pesanan', 'SHP-1001')->count());
    }

    public function test_archive_and_rts_orders_do_not_duplicate_or_pollute_profit_on_upsert(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $store = Store::create([
            'name' => 'Toko TikTok Archive',
            'platform' => 'tiktok_shop',
            'sync_mode' => 'api_active',
            'is_active' => true,
        ]);
        $courier = Courier::create([
            'official_name' => 'J&T Express',
            'is_active' => true,
        ]);
        $product = Product::create([
            'sku' => 'SKU-ARC-01',
            'name' => 'Produk Archive',
            'hpp' => 40000,
            'stock_physical' => 10,
            'stock_reserved' => 0,
            'is_active' => true,
        ]);

        /** @var OrderUpsertService $upsert */
        $upsert = app(OrderUpsertService::class);

        $archived = $upsert->upsertOrder(
            data: [
                'store_id' => $store->id,
                'no_pesanan' => 'TT-UNPAID-99',
                'nama_penerima' => 'Buyer Archive',
                'courier_id' => $courier->id,
                'marketplace_status' => 'UNPAID',
                'data_source' => 'api_sync',
                'items' => [
                    ['product_id' => $product->id, 'qty' => 1, 'harga_jual_per_pcs' => 100000],
                ],
            ],
            actorId: $admin->id
        );

        $this->assertSame('archived', $archived->status_gudang);
        $this->assertSame(0, (int) $product->fresh()->stock_reserved);

        // Replay upsert for same archived order -> no duplicate
        $replayed = $upsert->upsertOrder(
            data: [
                'store_id' => $store->id,
                'no_pesanan' => 'TT-UNPAID-99',
                'marketplace_status' => 'CANCELLED',
                'data_source' => 'webhook',
            ],
            actorId: $admin->id
        );

        $this->assertSame($archived->id, $replayed->id);
        $this->assertSame(1, Order::withoutGlobalScope('store')->where('store_id', $store->id)->where('no_pesanan', 'TT-UNPAID-99')->count());
    }

    public function test_config_header_aliases_normalize_id_en_variations_and_detect_unrecognized_headers(): void
    {
        $store = Store::create([
            'name' => 'Toko Config Alias',
            'platform' => 'shopee',
            'sync_mode' => 'manual_only',
            'is_active' => true,
        ]);

        Courier::create([
            'official_name' => 'SPX Express',
            'aliases' => ['SPX Express'],
            'is_active' => true,
        ]);

        Product::create([
            'sku' => 'SKU-CFG-01',
            'name' => 'Produk Config',
            'hpp' => 30000,
            'stock_physical' => 15,
            'stock_reserved' => 0,
            'is_active' => true,
        ]);

        /** @var BulkOrderService $bulkService */
        $bulkService = app(BulkOrderService::class);

        $validation = $bulkService->validateRows($store, [
            [
                'No. Pesanan' => 'CFG-ORD-01',
                'SKU Reference No.' => 'SKU-CFG-01',
                'Jumlah Produk' => '2',
                'Deal Price' => 'Rp 85.000',
                'Recipient Name' => 'Dewi',
                'Shipping Provider' => 'SPX Express',
                'AWB' => 'AWB-001',
                'Buyer Note' => 'Tolong cepat',
                'Kolom Asing Baru' => 'nilai-asing',
            ],
        ]);

        $this->assertSame(1, $validation['valid_rows']);
        $this->assertContains('kolom_asing_baru', $validation['unrecognized_headers']);
        $this->assertContains('no_pesanan', $validation['detected_headers']);
    }
}
