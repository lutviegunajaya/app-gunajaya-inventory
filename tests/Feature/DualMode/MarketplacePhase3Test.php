<?php

namespace Tests\Feature\DualMode;

use App\Models\Courier;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\Marketplace\ShippingLabelService;
use App\Services\OrderUpsertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MarketplacePhase3Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function createFixture(): array
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $cs = User::factory()->create(['role' => 'cs']);
        $gudang = User::factory()->create(['role' => 'gudang']);
        $ads = User::factory()->create(['role' => 'operator_iklan']);

        $store = Store::create([
            'name' => 'Toko Phase 3',
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'api_channel' => 'shopee',
            'api_shop_id' => 'SHOP-P3-001',
            'api_access_token' => 'token-p3',
            'api_token_expires_at' => now()->addDays(30),
            'is_active' => true,
        ]);
        $store->users()->attach([$cs->id => ['role_context' => 'cs']]);

        $courier = Courier::create([
            'official_name' => 'JNE',
            'code' => 'JNE',
            'is_active' => true,
        ]);

        $product = Product::create([
            'sku' => 'SKU-P3-01',
            'name' => 'Produk Phase 3',
            'hpp_avg' => 50000,
            'harga_jual_default' => 100000,
            'stock_physical' => 20,
            'stock_available' => 20,
            'is_active' => true,
        ]);

        return compact('admin', 'cs', 'gudang', 'ads', 'store', 'courier', 'product');
    }

    public function test_downloads_caches_and_cleans_up_shipping_label_pdf_without_mutating_status_gudang_or_stock_physical(): void
    {
        $fx = $this->createFixture();

        Http::fake([
            '*/api/v2/logistics/download_shipping_document*' => Http::response('%PDF-1.4 fake-label-content', 200),
        ]);

        $order = Order::create([
            'no_pesanan' => 'SHP-LBL-001',
            'store_id' => $fx['store']->id,
            'cs_id' => $fx['cs']->id,
            'courier_id' => $fx['courier']->id,
            'tanggal' => now()->toDateString(),
            'nama_penerima' => 'Budi',
            'status_pesanan' => 'sedang_diproses',
            'status_gudang' => 'antrean',
            'marketplace_status' => 'READY_TO_SHIP',
            'total_qty' => 1,
            'total_jual' => 100000,
        ]);

        $response = $this->actingAs($fx['gudang'])
            ->get(route('warehouse.queue.label-pdf', $order));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));

        $expectedPath = app(ShippingLabelService::class)->storagePath($order);
        Storage::disk('local')->assertExists($expectedPath);

        $order->refresh();
        $fx['product']->refresh();
        $this->assertSame('antrean', $order->status_gudang);
        $this->assertSame(20, $fx['product']->stock_physical);

        $deleted = app(ShippingLabelService::class)->cleanupExpiredLabels(0);
        $this->assertSame(0, $deleted);
    }

    public function test_creates_cs_rts_followup_and_pending_return_without_increasing_stock_physical_before_warehouse_confirmation(): void
    {
        $fx = $this->createFixture();

        /** @var OrderUpsertService $upsert */
        $upsert = app(OrderUpsertService::class);

        $order = $upsert->upsertOrder([
            'store_id' => $fx['store']->id,
            'no_pesanan' => 'SHP-RTS-001',
            'cs_id' => $fx['cs']->id,
            'courier_id' => $fx['courier']->id,
            'marketplace_status' => 'SHIPPED',
            'nama_penerima' => 'Siti',
            'data_source' => 'api_webhook',
            'items' => [
                ['product_id' => $fx['product']->id, 'qty' => 2, 'harga_jual_per_pcs' => 100000],
            ],
        ], $fx['cs']->id);

        $order->update(['status_gudang' => 'diterima_kurir']);

        $order = $upsert->upsertOrder([
            'store_id' => $fx['store']->id,
            'no_pesanan' => 'SHP-RTS-001',
            'cs_id' => $fx['cs']->id,
            'courier_id' => $fx['courier']->id,
            'marketplace_status' => 'CANCELLED',
            'nama_penerima' => 'Siti',
            'data_source' => 'api_webhook',
            'items' => [
                ['product_id' => $fx['product']->id, 'qty' => 2, 'harga_jual_per_pcs' => 100000],
            ],
        ], $fx['cs']->id);

        $order->refresh();
        $fx['product']->refresh();

        $this->assertTrue((bool) $order->rts_flag);
        $this->assertSame('pending_followup', $order->rts_followup_status);
        $this->assertSame(20, $fx['product']->stock_physical);

        $pendingReturn = OrderReturn::where('order_id', $order->id)->first();
        $this->assertNotNull($pendingReturn);
        $this->assertSame('pending', $pendingReturn->condition);

        $this->actingAs($fx['cs'])
            ->post(route('sales.rts-followup', $order), [
                'rts_followup_status' => 'contacted_courier',
                'notes' => 'Sudah hubungi kurir JNE untuk penjemputan balik.',
            ])
            ->assertRedirect();

        $order->refresh();
        $this->assertSame('contacted_courier', $order->rts_followup_status);
        $this->assertStringContainsString('[RTS Follow-up]', (string) $order->catatan);
    }

    public function test_separates_unpaid_and_cancelled_archive_from_active_warehouse_packing_queue(): void
    {
        $fx = $this->createFixture();

        /** @var OrderUpsertService $upsert */
        $upsert = app(OrderUpsertService::class);

        $upsert->upsertOrder([
            'store_id' => $fx['store']->id,
            'no_pesanan' => 'SHP-UNPAID-001',
            'cs_id' => $fx['cs']->id,
            'courier_id' => $fx['courier']->id,
            'marketplace_status' => 'UNPAID',
            'nama_penerima' => 'Andi',
            'data_source' => 'api_webhook',
            'items' => [['product_id' => $fx['product']->id, 'qty' => 1, 'harga_jual_per_pcs' => 100000]],
        ], $fx['cs']->id);

        $upsert->upsertOrder([
            'store_id' => $fx['store']->id,
            'no_pesanan' => 'SHP-READY-001',
            'cs_id' => $fx['cs']->id,
            'courier_id' => $fx['courier']->id,
            'marketplace_status' => 'READY_TO_SHIP',
            'nama_penerima' => 'Dewi',
            'data_source' => 'api_webhook',
            'items' => [['product_id' => $fx['product']->id, 'qty' => 1, 'harga_jual_per_pcs' => 100000]],
        ], $fx['cs']->id);

        $queueResponse = $this->actingAs($fx['gudang'])->get(route('warehouse.queue.index'));
        $queueResponse->assertOk();
        $queueResponse->assertDontSee('SHP-UNPAID-001');
        $queueResponse->assertSee('SHP-READY-001');

        $archiveResponse = $this->actingAs($fx['cs'])->get(route('sales.index', ['tab' => 'arsip_evaluasi']));
        $archiveResponse->assertOk();
        $archiveResponse->assertSee('SHP-UNPAID-001');
    }

    public function test_enforces_rbac_per_role_on_label_pdf_rts_followup_and_evaluation_archive(): void
    {
        $fx = $this->createFixture();

        $order = Order::create([
            'no_pesanan' => 'SHP-RBAC-001',
            'store_id' => $fx['store']->id,
            'cs_id' => $fx['cs']->id,
            'courier_id' => $fx['courier']->id,
            'tanggal' => now()->toDateString(),
            'nama_penerima' => 'Rina',
            'status_pesanan' => 'sedang_diproses',
            'status_gudang' => 'antrean',
            'marketplace_status' => 'READY_TO_SHIP',
            'rts_flag' => true,
            'rts_followup_status' => 'pending_followup',
            'total_qty' => 1,
            'total_jual' => 100000,
        ]);

        $this->actingAs($fx['cs'])->get(route('warehouse.queue.label-pdf', $order))->assertForbidden();
        $this->actingAs($fx['ads'])->get(route('warehouse.queue.label-pdf', $order))->assertForbidden();

        $this->actingAs($fx['gudang'])->post(route('sales.rts-followup', $order), [
            'rts_followup_status' => 'contacted_courier',
        ])->assertForbidden();
        $this->actingAs($fx['ads'])->post(route('sales.rts-followup', $order), [
            'rts_followup_status' => 'contacted_courier',
        ])->assertForbidden();

        Http::fake([
            '*/api/v2/logistics/download_shipping_document*' => Http::response('%PDF-1.4 admin-label', 200),
        ]);
        $this->actingAs($fx['admin'])->get(route('warehouse.queue.label-pdf', $order))->assertOk();
    }
}
