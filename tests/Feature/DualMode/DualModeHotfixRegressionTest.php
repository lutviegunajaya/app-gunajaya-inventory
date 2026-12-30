<?php

namespace Tests\Feature\DualMode;

use App\Models\Courier;
use App\Models\FeeSetting;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use App\Services\OrderUpsertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class DualModeHotfixRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function seedContext(string $syncMode = 'api_active'): array
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $cs = User::factory()->create(['role' => 'cs', 'is_active' => true]);
        $gudang = User::factory()->create(['role' => 'gudang', 'is_active' => true]);

        $store = Store::create([
            'name' => 'Toko Regression API',
            'platform' => 'shopee',
            'sync_mode' => $syncMode,
            'external_shop_id' => 'SHOP-REG-01',
            'is_active' => true,
        ]);

        UserStore::create([
            'user_id' => $cs->id,
            'store_id' => $store->id,
            'role_context' => 'cs',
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

        $location = Location::create(['code' => 'R-01', 'zone' => 'R', 'rack' => '01', 'level' => '01', 'name' => 'Rak R1']);
        $product = Product::create([
            'sku' => 'SKU-REG-001',
            'name' => 'Produk Regression',
            'hpp' => 15000.00,
            'stock_physical' => 40,
            'stock_reserved' => 0,
            'location_id' => $location->id,
            'is_active' => true,
        ]);

        $courier = Courier::create(['official_name' => 'SPX', 'code' => 'spx', 'is_active' => true]);

        return compact('admin', 'cs', 'gudang', 'store', 'product', 'courier');
    }

    public function test_cs_manual_order_and_bulk_csv_are_blocked_on_api_active_store_while_admin_override_is_audited(): void
    {
        $ctx = $this->seedContext('api_active');

        // 1. CS manual order blocked with 422 validation error
        $csManualResp = $this->actingAs($ctx['cs'])->post('/order', [
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'CS-MAN-001',
            'nama_penerima' => 'Andi',
            'courier_id' => $ctx['courier']->id,
            'items' => [
                ['product_id' => $ctx['product']->id, 'qty' => 1, 'harga_jual_per_pcs' => 50000],
            ],
        ]);
        $csManualResp->assertSessionHasErrors(['sync_mode']);
        $this->assertDatabaseMissing('orders', ['no_pesanan' => 'CS-MAN-001']);

        // 2. CS bulk CSV preview blocked with 422 JSON
        $csvContent = "no_pesanan,sku,qty,harga_jual,nama_penerima,kurir,no_resi,catatan\n"
            ."CS-CSV-001,SKU-REG-001,1,50000,Budi,SPX,,\n";
        $file = UploadedFile::fake()->createWithContent('bulk.csv', $csvContent);

        $csBulkResp = $this->actingAs($ctx['cs'])->postJson('/order/bulk/pratinjau', [
            'store_id' => $ctx['store']->id,
            'file' => $file,
        ]);
        $csBulkResp->assertStatus(422)->assertJsonValidationErrors(['sync_mode']);

        // 3. Admin manual order override with mandatory reason succeeds and logs to audit_logs
        $adminManualResp = $this->actingAs($ctx['admin'])->post('/order', [
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'ADM-MAN-001',
            'nama_penerima' => 'Andi',
            'courier_id' => $ctx['courier']->id,
            'admin_override' => true,
            'override_reason' => 'Darurat webhook Shopee timeout',
            'items' => [
                ['product_id' => $ctx['product']->id, 'qty' => 2, 'harga_jual_per_pcs' => 50000],
            ],
        ]);
        $adminManualResp->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['no_pesanan' => 'ADM-MAN-001']);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'dual_mode_override',
            'table_name' => 'stores',
            'record_id' => $ctx['store']->id,
            'user_id' => $ctx['admin']->id,
            'reason' => 'Darurat webhook Shopee timeout',
        ]);

        // 4. Admin bulk CSV override with mandatory reason succeeds through preview -> confirm -> job
        $adminFile = UploadedFile::fake()->createWithContent('admin_bulk.csv', $csvContent);
        $previewResp = $this->actingAs($ctx['admin'])->postJson('/order/bulk/pratinjau', [
            'store_id' => $ctx['store']->id,
            'file' => $adminFile,
            'admin_override' => true,
            'override_reason' => 'Import susulan dari seller center',
        ]);
        $previewResp->assertOk();
        $token = $previewResp->json('preview_token');

        $confirmResp = $this->actingAs($ctx['admin'])->postJson('/order/bulk/konfirmasi', [
            'preview_token' => $token,
            'admin_override' => true,
            'override_reason' => 'Import susulan dari seller center',
        ]);
        $confirmResp->assertOk();

        $this->assertDatabaseHas('orders', [
            'no_pesanan' => 'CS-CSV-001',
            'data_source' => 'csv_import',
        ]);
        $this->assertSame(3, $ctx['product']->fresh()->stock_reserved);
    }

    public function test_unpaid_archive_promotes_to_ready_to_ship_and_reserves_stock_only_once_on_replay(): void
    {
        $ctx = $this->seedContext('api_active');
        $service = app(OrderUpsertService::class);

        $archived = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'SHP-PROMOTE-001',
            'nama_penerima' => 'Lina',
            'courier_id' => $ctx['courier']->id,
            'data_source' => 'api_webhook',
            'marketplace_status' => 'UNPAID',
            'items' => [
                ['product_id' => $ctx['product']->id, 'qty' => 3, 'harga_jual_per_pcs' => 50000],
            ],
        ], $ctx['cs']->id);

        $this->assertSame('archived', $archived->status_gudang);
        $this->assertSame('unpaid', $archived->status_pesanan);
        $this->assertSame(0, $ctx['product']->fresh()->stock_reserved);

        // Master HPP changes before payment; archived item snapshot (15000.00) must be preserved
        $ctx['product']->update(['hpp' => 22000.00]);

        // Webhook READY_TO_SHIP arrives -> promotes order & reserves stock (3 pcs)
        $promoted = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'SHP-PROMOTE-001',
            'data_source' => 'api_webhook',
            'marketplace_status' => 'READY_TO_SHIP',
            'cs_id' => $ctx['admin']->id,
        ], $ctx['admin']->id);

        $this->assertSame($archived->id, $promoted->id);
        $this->assertSame('menunggu_packing', $promoted->status_gudang);
        $this->assertSame('sedang_diproses', $promoted->status_pesanan);
        $this->assertSame('READY_TO_SHIP', $promoted->marketplace_status);
        $this->assertSame($ctx['cs']->id, $promoted->cs_id);
        $this->assertSame('45000.00', (string) $promoted->total_hpp);
        $this->assertSame('15000.00', (string) $promoted->items->first()->hpp_snapshot);
        $this->assertGreaterThan(0, (float) $promoted->platform_fee_amount);
        $this->assertSame(3, $ctx['product']->fresh()->stock_reserved);
        $this->assertSame(37, $ctx['product']->fresh()->stock_available);

        // Replay READY_TO_SHIP webhook -> idempotent, must NOT double-reserve stock
        $replayed = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'SHP-PROMOTE-001',
            'data_source' => 'api_webhook',
            'marketplace_status' => 'READY_TO_SHIP',
        ], $ctx['admin']->id);

        $this->assertSame($promoted->id, $replayed->id);
        $this->assertSame(3, $ctx['product']->fresh()->stock_reserved);
        $this->assertSame(37, $ctx['product']->fresh()->stock_available);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'order.promoted_from_archive',
            'table_name' => 'orders',
            'record_id' => $promoted->id,
        ]);
    }

    public function test_webhook_cancelled_releases_stock_when_in_packing_and_routes_to_rts_when_handed_over(): void
    {
        $ctx = $this->seedContext('api_active');
        $service = app(OrderUpsertService::class);

        // Case A: Order in menunggu_packing -> CANCELLED releases reserved stock idempotently
        $packingOrder = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'SHP-CAN-PACK-001',
            'nama_penerima' => 'Rina',
            'courier_id' => $ctx['courier']->id,
            'data_source' => 'api_webhook',
            'marketplace_status' => 'READY_TO_SHIP',
            'items' => [
                ['product_id' => $ctx['product']->id, 'qty' => 4, 'harga_jual_per_pcs' => 50000],
            ],
        ], $ctx['cs']->id);

        $this->assertSame(4, $ctx['product']->fresh()->stock_reserved);

        $cancelled = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'SHP-CAN-PACK-001',
            'data_source' => 'api_webhook',
            'marketplace_status' => 'CANCELLED',
        ], $ctx['admin']->id);

        $this->assertSame('dibatalkan', $cancelled->status_pesanan);
        $this->assertSame('archived', $cancelled->status_gudang);
        $this->assertSame(0, $ctx['product']->fresh()->stock_reserved);
        $this->assertSame(40, $ctx['product']->fresh()->stock_physical);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'order.webhook_cancelled',
            'record_id' => $cancelled->id,
        ]);

        // Replay CANCELLED -> idempotent, stock remains 40 physical / 0 reserved
        $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'SHP-CAN-PACK-001',
            'data_source' => 'api_webhook',
            'marketplace_status' => 'CANCELLED',
        ], $ctx['admin']->id);
        $this->assertSame(0, $ctx['product']->fresh()->stock_reserved);
        $this->assertSame(40, $ctx['product']->fresh()->stock_physical);

        // Case B: Order already diterima_kurir -> CANCELLED routes to RTS/Retur without auto-restock
        $shippedOrder = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'SHP-CAN-RTS-001',
            'nama_penerima' => 'Dedi',
            'courier_id' => $ctx['courier']->id,
            'data_source' => 'api_webhook',
            'marketplace_status' => 'SHIPPED',
            'items' => [
                ['product_id' => $ctx['product']->id, 'qty' => 2, 'harga_jual_per_pcs' => 50000],
            ],
        ], $ctx['cs']->id);

        // Simulate warehouse handover already deducted physical & reserved stock
        $shippedOrder->forceFill([
            'status_gudang' => 'diterima_kurir',
            'status_pesanan' => 'sedang_dikirim',
        ])->save();
        $ctx['product']->refresh()->update(['stock_physical' => 38, 'stock_reserved' => 0]);

        $rtsOrder = $service->upsertOrder([
            'store_id' => $ctx['store']->id,
            'no_pesanan' => 'SHP-CAN-RTS-001',
            'data_source' => 'api_webhook',
            'marketplace_status' => 'CANCELLED',
        ], $ctx['admin']->id);

        $this->assertSame('retur', $rtsOrder->status_pesanan);
        $this->assertSame('diterima_kurir', $rtsOrder->status_gudang);
        $this->assertTrue($rtsOrder->rts_flag);
        $this->assertSame('pending_followup', $rtsOrder->rts_followup_status);

        // Physical stock MUST NOT be restored until Gudang confirms physically
        $this->assertSame(38, $ctx['product']->fresh()->stock_physical);
        $this->assertSame(0, $ctx['product']->fresh()->stock_reserved);

        $orderReturn = OrderReturn::where('order_id', $rtsOrder->id)->first();
        $this->assertNotNull($orderReturn);
        $this->assertSame('pending', $orderReturn->condition);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'order.webhook_rts_detected',
            'record_id' => $rtsOrder->id,
        ]);
    }
}
