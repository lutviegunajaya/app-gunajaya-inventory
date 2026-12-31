<?php

namespace Tests\Feature\DualMode;

use App\Models\AuditLog;
use App\Models\Courier;
use App\Models\FeeSetting;
use App\Models\HandoverLog;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\OrderUpsertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OrderUpsertServiceTest extends TestCase
{
    use RefreshDatabase;

    private function seedContext(string $syncMode = 'manual_only'): array
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $cs = User::factory()->create(['role' => 'cs', 'is_active' => true]);

        $store = Store::create([
            'name' => 'Toko Dual Mode',
            'platform' => 'shopee',
            'sync_mode' => $syncMode,
            'is_active' => true,
        ]);

        FeeSetting::create([
            'store_id' => $store->id,
            'platform_fee_pct' => 22.50,
            'marketplace_fixed_fee' => 1250.00,
            'refund_fixed_fee_on_return' => true,
            'packing_fee' => 600.00,
            'ad_benchmark_pct' => 11.00,
            'return_benchmark_pct' => 9.00,
            'target_margin_pct' => 13.00,
            'warning_margin_before_ad_pct' => 33.00,
            'warning_margin_after_ad_pct' => 22.00,
            'wholesale_hpp_threshold' => 2000.00,
            'effective_from' => now()->toDateString(),
        ]);

        $location = Location::create(['code' => 'A-01', 'zone' => 'A', 'rack' => '01', 'level' => '01', 'name' => 'Rak A1']);
        $product = Product::create([
            'sku' => 'SKU-DM-001',
            'name' => 'Produk Dual Mode',
            'hpp' => 10000.00,
            'stock_physical' => 50,
            'stock_reserved' => 0,
            'location_id' => $location->id,
            'is_active' => true,
        ]);

        $courier = Courier::create(['official_name' => 'JNE', 'code' => 'jne', 'is_active' => true]);

        return compact('admin', 'cs', 'store', 'product', 'courier');
    }

    public function test_upsert_is_idempotent_on_store_id_and_no_pesanan(): void
    {
        $ctx = $this->seedContext('api_active');
        $service = app(OrderUpsertService::class);

        $payload = [
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'SHP-2026-0001',
            'nama_penerima' => 'Budi',
            'courier_id' => $ctx['courier']->id,
            'data_source' => 'api_webhook',
            'marketplace_status' => 'READY_TO_SHIP',
            'items' => [
                ['product_id' => $ctx['product']->id, 'qty' => 2, 'harga_jual_per_pcs' => 25000],
            ],
        ];

        $first = $service->upsertOrder($payload, $ctx['cs']->id);
        $second = $service->upsertOrder(array_merge($payload, [
            'no_resi' => 'JNE-RESI-999',
            'marketplace_status' => 'SHIPPED',
        ]), $ctx['cs']->id);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Order::withoutGlobalScope('store')->where('store_id', $ctx['store']->id)->count());
        $this->assertSame('JNE-RESI-999', $second->no_resi);
        $this->assertSame('SHIPPED', $second->marketplace_status);
    }

    public function test_api_active_blocks_cs_csv_and_manual_input_but_allows_admin_override_with_audit(): void
    {
        $ctx = $this->seedContext('api_active');
        $service = app(OrderUpsertService::class);

        $payload = [
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'MAN-2026-0001',
            'nama_penerima' => 'Siti',
            'courier_id' => $ctx['courier']->id,
            'data_source' => 'csv_import',
            'items' => [
                ['product_id' => $ctx['product']->id, 'qty' => 1, 'harga_jual_per_pcs' => 25000],
            ],
        ];

        try {
            $service->upsertOrder($payload, $ctx['cs']->id);
            $this->fail('Expected ValidationException for CS csv_import on api_active store.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('sync_mode', $e->errors());
        }

        $order = $service->upsertOrder(
            $payload,
            $ctx['admin']->id,
            adminOverride: true,
            overrideReason: 'Darurat webhook Shopee sedang gangguan',
        );

        $this->assertSame('MAN-2026-0001', $order->no_pesanan);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'dual_mode_override',
            'table_name' => 'stores',
            'record_id' => $ctx['store']->id,
            'user_id' => $ctx['admin']->id,
        ]);
    }

    public function test_upsert_protects_locked_fields_on_existing_order(): void
    {
        $ctx = $this->seedContext('api_active');
        $service = app(OrderUpsertService::class);

        $order = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'SHP-LOCK-001',
            'nama_penerima' => 'Andi',
            'courier_id' => $ctx['courier']->id,
            'data_source' => 'api_webhook',
            'marketplace_status' => 'READY_TO_SHIP',
            'items' => [
                ['product_id' => $ctx['product']->id, 'qty' => 1, 'harga_jual_per_pcs' => 25000],
            ],
        ], $ctx['cs']->id);

        $order->forceFill([
            'status_gudang' => 'diterima_kurir',
            'is_reviewed_by_admin' => true,
            'admin_review_notes' => 'Catatan audit internal',
        ])->save();

        $updated = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'SHP-LOCK-001',
            'cs_id' => $ctx['admin']->id,
            'total_hpp' => 999999.00,
            'status_gudang' => 'menunggu_packing',
            'is_reviewed_by_admin' => false,
            'admin_review_notes' => 'Tertimpa',
            'marketplace_status' => 'COMPLETED',
            'escrow_payout_actual' => 18500.00,
            'data_source' => 'api_webhook',
        ], $ctx['admin']->id);

        $this->assertSame($ctx['cs']->id, $updated->cs_id);
        $this->assertSame('10000.00', (string) $updated->total_hpp);
        $this->assertSame('diterima_kurir', $updated->status_gudang);
        $this->assertTrue($updated->is_reviewed_by_admin);
        $this->assertSame('Catatan audit internal', $updated->admin_review_notes);
        $this->assertSame('COMPLETED', $updated->marketplace_status);
        $this->assertSame('18500.00', (string) $updated->escrow_payout_actual);
    }

    public function test_unpaid_and_cancelled_orders_are_archived_without_deducting_stock(): void
    {
        $ctx = $this->seedContext('api_active');
        $service = app(OrderUpsertService::class);

        $unpaid = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'SHP-UNPAID-001',
            'nama_penerima' => 'Belum Bayar',
            'courier_id' => $ctx['courier']->id,
            'data_source' => 'api_webhook',
            'marketplace_status' => 'UNPAID',
            'items' => [
                ['product_id' => $ctx['product']->id, 'qty' => 5, 'harga_jual_per_pcs' => 25000],
            ],
        ], $ctx['cs']->id);

        $cancelled = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'SHP-CANCEL-001',
            'nama_penerima' => 'Dibatalkan',
            'courier_id' => $ctx['courier']->id,
            'data_source' => 'api_webhook',
            'marketplace_status' => 'CANCELLED',
            'items' => [
                ['product_id' => $ctx['product']->id, 'qty' => 3, 'harga_jual_per_pcs' => 25000],
            ],
        ], $ctx['cs']->id);

        $product = $ctx['product']->fresh();

        $this->assertSame('archived', $unpaid->status_gudang);
        $this->assertSame('unpaid', $unpaid->status_pesanan);
        $this->assertSame('archived', $cancelled->status_gudang);
        $this->assertSame('dibatalkan', $cancelled->status_pesanan);
        $this->assertSame(50, $product->stock_physical);
        $this->assertSame(0, $product->stock_reserved);
    }

    public function test_upsert_across_api_webhook_and_csv_import_does_not_create_duplicate_rows(): void
    {
        $ctx = $this->seedContext('fallback');
        $service = app(OrderUpsertService::class);

        $webhookOrder = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'CROSS-2026-0001',
            'nama_penerima' => 'Dina',
            'courier_id' => $ctx['courier']->id,
            'data_source' => 'api_webhook',
            'marketplace_status' => 'READY_TO_SHIP',
            'items' => [
                ['product_id' => $ctx['product']->id, 'qty' => 1, 'harga_jual_per_pcs' => 30000],
            ],
        ], $ctx['cs']->id);

        // Repeat with csv_import on same (store_id, no_pesanan)
        $csvUpsert = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'CROSS-2026-0001',
            'nama_penerima' => 'Dina',
            'courier_id' => $ctx['courier']->id,
            'data_source' => 'csv_import',
            'no_resi' => 'JNE-CSV-123',
            'items' => [
                ['product_id' => $ctx['product']->id, 'qty' => 1, 'harga_jual_per_pcs' => 30000],
            ],
        ], $ctx['cs']->id);

        $this->assertSame($webhookOrder->id, $csvUpsert->id);
        $this->assertSame('api_webhook', $csvUpsert->data_source);
        $this->assertSame(1, Order::withoutGlobalScope('store')
            ->where('store_id', $ctx['store']->id)
            ->where('no_pesanan', 'CROSS-2026-0001')
            ->count());

        // Reverse direction: csv_import first, then api_webhook
        $csvFirst = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'CROSS-2026-0002',
            'nama_penerima' => 'Rudi',
            'courier_id' => $ctx['courier']->id,
            'data_source' => 'csv_import',
            'items' => [
                ['product_id' => $ctx['product']->id, 'qty' => 2, 'harga_jual_per_pcs' => 30000],
            ],
        ], $ctx['cs']->id);

        $webhookSecond = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'CROSS-2026-0002',
            'data_source' => 'api_webhook',
            'marketplace_status' => 'SHIPPED',
            'no_resi' => 'JNE-API-456',
        ], $ctx['admin']->id);

        $this->assertSame($csvFirst->id, $webhookSecond->id);
        $this->assertSame('csv_import', $webhookSecond->data_source);
        $this->assertSame('SHIPPED', $webhookSecond->marketplace_status);
        $this->assertSame('JNE-API-456', $webhookSecond->no_resi);
        $this->assertSame(1, Order::withoutGlobalScope('store')
            ->where('store_id', $ctx['store']->id)
            ->where('no_pesanan', 'CROSS-2026-0002')
            ->count());
    }

    public function test_api_active_requires_admin_and_reason_for_override(): void
    {
        $ctx = $this->seedContext('api_active');
        $service = app(OrderUpsertService::class);

        $payload = [
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'MAN-2026-0002',
            'nama_penerima' => 'Tono',
            'courier_id' => $ctx['courier']->id,
            'data_source' => 'manual_input',
            'items' => [
                ['product_id' => $ctx['product']->id, 'qty' => 1, 'harga_jual_per_pcs' => 25000],
            ],
        ];

        // CS manual_input is rejected
        try {
            $service->upsertOrder($payload, $ctx['cs']->id, adminOverride: true, overrideReason: 'Coba bypass');
            $this->fail('Expected ValidationException when non-admin attempts override.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('sync_mode', $e->errors());
        }

        // Admin override without reason is rejected
        try {
            $service->upsertOrder($payload, $ctx['admin']->id, adminOverride: true, overrideReason: '   ');
            $this->fail('Expected ValidationException when admin override reason is empty.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('override_reason', $e->errors());
        }

        $this->assertDatabaseMissing('orders', ['no_pesanan' => 'MAN-2026-0002']);
    }

    public function test_upsert_preserves_item_hpp_snapshot_handover_log_and_return_confirmation(): void
    {
        $ctx = $this->seedContext('api_active');
        $gudang = User::factory()->create(['role' => 'gudang', 'is_active' => true]);
        $service = app(OrderUpsertService::class);

        $order = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'SHP-FULL-LOCK-001',
            'nama_penerima' => 'Sari',
            'courier_id' => $ctx['courier']->id,
            'data_source' => 'api_webhook',
            'marketplace_status' => 'READY_TO_SHIP',
            'items' => [
                ['product_id' => $ctx['product']->id, 'qty' => 2, 'harga_jual_per_pcs' => 30000],
            ],
        ], $ctx['cs']->id);

        // Master product HPP changes later; existing order item snapshot must stay 10000.00
        $ctx['product']->update(['hpp' => 18500.00]);

        $handoverAt = now()->subHours(2);
        $order->forceFill([
            'status_gudang' => 'diterima_kurir',
            'warehouse_status_changed_at' => $handoverAt,
            'pickup_session' => '16:00',
        ])->save();

        $handoverLog = HandoverLog::create([
            'order_id' => $order->id,
            'courier_id' => $ctx['courier']->id,
            'pickup_session' => '16:00',
            'handover_date' => now()->toDateString(),
            'method' => 'scan',
            'user_id' => $gudang->id,
        ]);

        $confirmedAt = now()->subHour();
        $orderReturn = OrderReturn::create([
            'order_id' => $order->id,
            'reason' => 'Pembeli menolak COD',
            'has_marketplace_tag' => true,
            'shipping_bearer' => 'marketplace',
            'condition' => 'sellable',
            'hpp_loss' => 0.00,
            'packing_loss' => 600.00,
            'shipping_loss' => 0.00,
            'confirmed_by' => $gudang->id,
            'confirmed_at' => $confirmedAt,
        ]);

        $stockBefore = $ctx['product']->fresh()->stock_physical;

        $updated = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'SHP-FULL-LOCK-001',
            'data_source' => 'api_webhook',
            'marketplace_status' => 'RTS',
            'rts_flag' => true,
            'status_gudang' => 'menunggu_packing',
            'pickup_session' => '12:00',
            'cs_id' => $ctx['admin']->id,
            'total_hpp' => 500000.00,
        ], $ctx['admin']->id);

        $this->assertSame('RTS', $updated->marketplace_status);
        $this->assertTrue($updated->rts_flag);
        $this->assertSame('diterima_kurir', $updated->status_gudang);
        $this->assertSame('16:00', $updated->pickup_session);
        $this->assertSame($ctx['cs']->id, $updated->cs_id);
        $this->assertSame('20000.00', (string) $updated->total_hpp);
        $this->assertSame('10000.00', (string) $updated->items->first()->hpp_snapshot);

        $this->assertSame($gudang->id, $handoverLog->fresh()->user_id);
        $this->assertSame('scan', $handoverLog->fresh()->method);
        $this->assertSame('sellable', $orderReturn->fresh()->condition);
        $this->assertSame($gudang->id, $orderReturn->fresh()->confirmed_by);
        $this->assertSame($stockBefore, $ctx['product']->fresh()->stock_physical);
    }

    public function test_unpaid_and_cancelled_archive_succeeds_even_with_zero_stock(): void
    {
        $ctx = $this->seedContext('api_active');
        $ctx['product']->update(['stock_physical' => 0, 'stock_reserved' => 0]);

        $service = app(OrderUpsertService::class);

        $unpaid = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'SHP-ZERO-UNPAID',
            'nama_penerima' => 'Zero Stock',
            'courier_id' => $ctx['courier']->id,
            'data_source' => 'api_webhook',
            'marketplace_status' => 'UNPAID',
            'items' => [
                ['product_id' => $ctx['product']->id, 'qty' => 10, 'harga_jual_per_pcs' => 25000],
            ],
        ], $ctx['cs']->id);

        $this->assertSame('archived', $unpaid->status_gudang);
        $this->assertSame('unpaid', $unpaid->status_pesanan);
        $this->assertSame(0, $ctx['product']->fresh()->stock_physical);
        $this->assertSame(0, $ctx['product']->fresh()->stock_reserved);
    }

    public function test_csv_import_does_not_overwrite_existing_or_locked_order_and_empty_resi_is_ignored(): void
    {
        $ctx = $this->seedContext('hybrid_fallback');
        $service = app(OrderUpsertService::class);

        $created = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'SHP-HYBRID-LOCK-1',
            'nama_penerima' => 'Budi',
            'courier_id' => $ctx['courier']->id,
            'no_resi' => 'RESI-ASLI-001',
            'data_source' => 'api_webhook',
            'marketplace_status' => 'READY_TO_SHIP',
            'items' => [
                ['product_id' => $ctx['product']->id, 'qty' => 1, 'harga_jual_per_pcs' => 25000],
            ],
        ], $ctx['cs']->id);

        $created->forceFill(['status_pesanan' => 'dibatalkan'])->save();

        // Late CSV import with same (store_id, no_pesanan) and empty/different resi must not overwrite
        $afterCsv = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'SHP-HYBRID-LOCK-1',
            'nama_penerima' => 'Budi Baru',
            'courier_id' => $ctx['courier']->id,
            'no_resi' => '',
            'data_source' => 'csv_import',
            'items' => [
                ['product_id' => $ctx['product']->id, 'qty' => 1, 'harga_jual_per_pcs' => 25000],
            ],
        ], $ctx['cs']->id);

        $this->assertSame($created->id, $afterCsv->id);
        $this->assertSame('RESI-ASLI-001', $afterCsv->no_resi);
        $this->assertSame('dibatalkan', $afterCsv->status_pesanan);

        // API webhook with empty no_resi must also not wipe existing no_resi
        $afterEmptyWebhook = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'SHP-HYBRID-LOCK-1',
            'nama_penerima' => 'Budi',
            'courier_id' => $ctx['courier']->id,
            'no_resi' => '',
            'data_source' => 'api_webhook',
            'marketplace_status' => 'READY_TO_SHIP',
            'items' => [
                ['product_id' => $ctx['product']->id, 'qty' => 1, 'harga_jual_per_pcs' => 25000],
            ],
        ], $ctx['cs']->id);

        $this->assertSame('RESI-ASLI-001', $afterEmptyWebhook->no_resi);
    }

    public function test_duplicate_no_resi_across_api_and_manual_is_rejected_and_scientific_notation_normalized(): void
    {
        $ctx = $this->seedContext('hybrid_fallback');
        $service = app(OrderUpsertService::class);

        $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'SHP-API-RESI-1',
            'nama_penerima' => 'Ani',
            'courier_id' => $ctx['courier']->id,
            'no_resi' => 'RESI-UNIK-999',
            'data_source' => 'api_webhook',
            'marketplace_status' => 'READY_TO_SHIP',
            'items' => [
                ['product_id' => $ctx['product']->id, 'qty' => 1, 'harga_jual_per_pcs' => 25000],
            ],
        ], $ctx['cs']->id);

        try {
            $service->upsertOrder([
                'store_id' => $ctx['store']->id,
                'no_pesanan' => 'SHP-MANUAL-RESI-2',
                'nama_penerima' => 'Budi',
                'courier_id' => $ctx['courier']->id,
                'no_resi' => 'RESI-UNIK-999',
                'data_source' => 'manual_input',
                'items' => [
                    ['product_id' => $ctx['product']->id, 'qty' => 1, 'harga_jual_per_pcs' => 25000],
                ],
            ], $ctx['cs']->id);
            $this->fail('Expected ValidationException for duplicate no_resi across modes.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('no_resi', $e->errors());
        }

        $bulkService = app(\App\Services\BulkOrderService::class);
        $normalized = $bulkService->normalizeMarketplaceRow([
            'no_pesanan' => '2.41231E+13',
            'no_resi' => '9.87654E+11',
            'sku' => 'SKU-001',
            'qty' => '1',
            'harga_jual' => '25000',
            'nama_penerima' => 'Ani',
            'kurir' => 'JNE',
        ]);

        $this->assertSame('24123100000000', $normalized['no_pesanan']);
        $this->assertSame('987654000000', $normalized['no_resi']);
    }
}
