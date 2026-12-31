<?php

namespace Tests\Feature\DualMode;

use App\Models\AuditLog;
use App\Models\Courier;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\Marketplace\MarketplaceStatusMapper;
use App\Services\Marketplace\ShippingLabelService;
use App\Services\OrderUpsertService;
use App\Services\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class MarketplaceStatusMapperTest extends TestCase
{
    use RefreshDatabase;

    public function test_maps_shopee_and_tiktok_statuses_to_umbrella_tabs(): void
    {
        $mapper = app(MarketplaceStatusMapper::class);

        $this->assertSame('perlu_diproses', $mapper->map('READY_TO_SHIP', logUnknown: false)['status_pesanan']);
        $this->assertSame('perlu_diproses', $mapper->map('AWAITING_SHIPMENT', logUnknown: false)['status_pesanan']);
        $this->assertSame('sedang_diproses', $mapper->map('PROCESSED', logUnknown: false)['status_pesanan']);
        $this->assertSame('sedang_dikirim', $mapper->map('SHIPPED', logUnknown: false)['status_pesanan']);
        $this->assertSame('sedang_dikirim', $mapper->map('IN_TRANSIT', logUnknown: false)['status_pesanan']);
        $this->assertSame('pesanan_selesai', $mapper->map('COMPLETED', logUnknown: false)['status_pesanan']);
        $this->assertSame('pesanan_selesai', $mapper->map('LOGISTICS_DELIVERY_DONE', logUnknown: false)['status_pesanan']);

        $rts = $mapper->map('TO_RETURN', logUnknown: false);
        $this->assertSame('retur', $rts['status_pesanan']);
        $this->assertTrue($rts['is_rts']);
    }

    public function test_unknown_marketplace_status_is_audited_and_preserves_safe_status(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $store = Store::create([
            'name' => 'Shopee Test Store',
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'is_active' => true,
        ]);
        $product = Product::create([
            'sku' => 'SKU-UNK-001',
            'name' => 'Produk Test',
            'hpp' => 25000,
            'stock_physical' => 10,
            'stock_reserved' => 0,
            'stock_broken' => 0,
        ]);

        $courier = Courier::create([
            'official_name' => 'JNE',
            'pickup_sessions' => ['pagi'],
            'is_active' => true,
        ]);

        $upsert = app(OrderUpsertService::class);
        $order = $upsert->upsertOrder([
            'store_id' => $store->id,
            'courier_id' => $courier->id,
            'no_pesanan' => 'SHP-UNK-001',
            'data_source' => 'api_webhook',
            'marketplace_status' => 'READY_TO_SHIP',
            'nama_penerima' => 'Budi',
            'items' => [
                ['product_id' => $product->id, 'qty' => 1, 'harga_jual_per_pcs' => 50000],
            ],
        ], $admin->id);

        $this->assertSame('perlu_diproses', $order->status_pesanan);

        $updated = $upsert->upsertOrder([
            'store_id' => $store->id,
            'no_pesanan' => 'SHP-UNK-001',
            'data_source' => 'api_webhook',
            'marketplace_status' => 'NEW_FUTURE_STATUS_XYZ',
        ], $admin->id);

        $this->assertSame('NEW_FUTURE_STATUS_XYZ', $updated->marketplace_status);
        $this->assertSame('perlu_diproses', $updated->status_pesanan);

        $audit = AuditLog::query()
            ->where('action', 'marketplace_status.unknown')
            ->where('record_id', $order->id)
            ->first();

        $this->assertNotNull($audit);
        $this->assertTrue($audit->new_values['unknown_status_flag'] ?? false);
        $this->assertSame('NEW_FUTURE_STATUS_XYZ', $audit->new_values['marketplace_status'] ?? null);
    }

    public function test_limited_manual_transition_when_arrange_shipment_off_and_label_lock_on_cancel(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $store = Store::create([
            'name' => 'Shopee Fallback Store',
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'allow_api_arrange_shipment' => false,
            'is_active' => true,
        ]);
        $product = Product::create([
            'sku' => 'SKU-LIM-001',
            'name' => 'Produk Limited',
            'hpp' => 20000,
            'stock_physical' => 10,
            'stock_reserved' => 0,
            'stock_broken' => 0,
        ]);
        $courier = Courier::create([
            'official_name' => 'JNE',
            'pickup_sessions' => ['pagi'],
            'is_active' => true,
        ]);

        $order = app(OrderUpsertService::class)->upsertOrder([
            'store_id' => $store->id,
            'courier_id' => $courier->id,
            'no_pesanan' => 'SHP-LIM-001',
            'data_source' => 'api_webhook',
            'marketplace_status' => 'READY_TO_SHIP',
            'nama_penerima' => 'Siti',
            'items' => [
                ['product_id' => $product->id, 'qty' => 1, 'harga_jual_per_pcs' => 50000],
            ],
        ], $cs->id);

        $this->assertSame('perlu_diproses', $order->status_pesanan);

        // Tolak lompat ke pesanan_selesai
        $salesService = app(SalesService::class);
        try {
            $salesService->updateOrderStatus($order, 'pesanan_selesai', 'Coba lompat', $cs);
            $this->fail('Expected ValidationException when jumping status');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // Izinkan transisi terbatas perlu_diproses -> sedang_diproses
        $updated = $salesService->updateOrderStatus($order, 'sedang_diproses', null, $cs);
        $this->assertSame('sedang_diproses', $updated->status_pesanan);
        $this->assertSame('menunggu_packing', $updated->status_gudang);

        $audit = AuditLog::query()
            ->where('action', 'order.manual_fallback_arrange')
            ->where('record_id', $order->id)
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame('manual_fallback_arrange', $audit->new_values['source'] ?? null);

        // Batalkan order dan pastikan cetak label diblokir
        $cancelled = app(OrderUpsertService::class)->upsertOrder([
            'store_id' => $store->id,
            'no_pesanan' => 'SHP-LIM-001',
            'data_source' => 'api_webhook',
            'marketplace_status' => 'CANCELLED',
        ], $cs->id);

        $this->assertSame('dibatalkan', $cancelled->status_pesanan);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('label dikunci');
        app(ShippingLabelService::class)->ensureLabelPdf($cancelled);
    }
}
