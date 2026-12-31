<?php

namespace Tests\Feature\DualMode;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class StatusUpdateAlignmentTest extends TestCase
{
    use RefreshDatabase;

    private function makeCsUserWithStore(string $syncMode = 'hybrid_fallback', bool $allowArrange = true): array
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $store = Store::create([
            'name' => 'Toko Test ' . uniqid(),
            'platform' => 'shopee',
            'is_active' => true,
            'sync_mode' => $syncMode,
            'allow_api_arrange_shipment' => $allowArrange,
        ]);
        UserStore::create(['user_id' => $cs->id, 'store_id' => $store->id, 'role_context' => 'cs']);

        return [$cs, $store];
    }

    private function makeOrder(Store $store, User $user, array $overrides = []): Order
    {
        return Order::create(array_merge([
            'store_id' => $store->id,
            'cs_id' => $user->id,
            'tanggal' => now()->toDateString(),
            'no_pesanan' => 'ORD-' . uniqid(),
            'nama_penerima' => 'Budi',
            'nama_pembeli' => 'Budi',
            'status_pesanan' => 'sedang_diproses',
            'status_gudang' => 'menunggu_packing',
            'total_harga_produk' => 10000,
            'total_pembayaran' => 10000,
            'hpp_total' => 5000,
            'biaya_platform' => 0,
            'estimasi_profit' => 5000,
            'tanggal_order' => now(),
            'created_by' => $user->id,
        ], $overrides));
    }

    public function test_blocks_non_admin_single_status_update_on_label_locked_or_dibatalkan_order_and_logs_audit(): void
    {
        [$cs, $store] = $this->makeCsUserWithStore('hybrid_fallback', true);

        $order = $this->makeOrder($store, $cs, [
            'status_pesanan' => 'dibatalkan',
            'status_gudang' => 'menunggu_packing',
        ]);

        $this->actingAs($cs)
            ->post(route('sales.update-status', $order), [
                'status' => 'pesanan_selesai',
                'reason' => 'Coba ubah order dibatalkan',
            ])
            ->assertForbidden();

        $this->assertSame('dibatalkan', $order->fresh()->status_pesanan);
    }

    public function test_blocks_non_admin_bulk_ui_status_update_on_api_active_store_and_logs_audit(): void
    {
        [$cs, $store] = $this->makeCsUserWithStore('api_active', true);

        $order = $this->makeOrder($store, $cs, [
            'status_pesanan' => 'sedang_diproses',
            'status_gudang' => 'menunggu_packing',
        ]);

        $this->actingAs($cs)
            ->post(route('sales.bulk-update'), [
                'order_ids' => [$order->id],
                'status' => 'pesanan_selesai',
                'reason' => 'Bulk UI test',
            ])
            ->assertSessionHasErrors('status');

        $this->assertSame('sedang_diproses', $order->fresh()->status_pesanan);
        $this->assertTrue(
            AuditLog::where('action', 'order.status_update_rejected')
                ->where('record_id', $order->id)
                ->exists()
        );
    }

    public function test_manual_cancellation_sets_label_locked_and_prevents_double_stock_reversal(): void
    {
        [$cs, $store] = $this->makeCsUserWithStore('manual_only', true);
        $product = Product::create([
            'sku' => 'SKU-' . uniqid(),
            'name' => 'Produk Test',
            'hpp' => 5000,
            'stock_physical' => 10,
            'stock_reserved' => 2,
        ]);

        $order = $this->makeOrder($store, $cs, [
            'status_pesanan' => 'sedang_diproses',
            'status_gudang' => 'menunggu_packing',
            'label_locked' => false,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'qty' => 2,
            'harga_jual_per_pcs' => 10000,
            'subtotal' => 20000,
            'hpp_snapshot' => 5000,
        ]);

        $this->actingAs($cs)
            ->post(route('sales.update-status', $order), [
                'status' => 'dibatalkan',
                'reason' => 'Pembeli batal',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('dibatalkan', $order->fresh()->status_pesanan);
        $this->assertSame(0, $product->fresh()->stock_reserved);

        // Attempt second status change on cancelled/locked order is blocked
        $this->actingAs($cs)
            ->post(route('sales.update-status', $order), [
                'status' => 'sedang_diproses',
                'reason' => 'Ulangi',
            ])
            ->assertForbidden();

        $this->assertSame(0, $product->fresh()->stock_reserved);
    }

    public function test_bulk_status_csv_preview_rejects_label_locked_and_dibatalkan_orders_and_supports_new_aliases(): void
    {
        [$cs, $store] = $this->makeCsUserWithStore('hybrid_fallback', true);

        $this->makeOrder($store, $cs, [
            'no_pesanan' => 'ORD-LOCKED-1',
            'status_pesanan' => 'dibatalkan',
            'label_locked' => true,
        ]);
        $this->makeOrder($store, $cs, [
            'no_pesanan' => 'ORD-OPEN-2',
            'status_pesanan' => 'perlu_diproses',
            'label_locked' => false,
        ]);

        $csv = "no_pesanan,status\nORD-LOCKED-1,completed\nORD-OPEN-2,sedang diproses\n";
        $file = UploadedFile::fake()->createWithContent('status.csv', $csv);

        $response = $this->actingAs($cs)
            ->postJson(route('sales.bulk-status.preview'), [
                'store_id' => $store->id,
                'file' => $file,
            ]);

        $response->assertOk();
        $this->assertSame(1, $response->json('valid_count'));
        $this->assertSame(1, $response->json('failed_count'));
        $this->assertSame('sedang_diproses', $response->json('valid_rows.0.target_status'));
        $this->assertStringContainsString('label_locked', (string) $response->json('failed_rows.0.error'));
    }

    public function test_manual_cancellation_followed_by_marketplace_cancellation_does_not_double_reverse_stock(): void
    {
        [$cs, $store] = $this->makeCsUserWithStore('hybrid_fallback', true);
        $product = Product::create([
            'sku' => 'SKU-' . uniqid(),
            'name' => 'Produk Idempoten',
            'hpp' => 5000,
            'stock_physical' => 10,
            'stock_reserved' => 3,
        ]);

        $order = $this->makeOrder($store, $cs, [
            'status_pesanan' => 'sedang_diproses',
            'status_gudang' => 'menunggu_packing',
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'qty' => 3,
            'harga_jual_per_pcs' => 10000,
            'subtotal' => 30000,
            'hpp_snapshot' => 5000,
        ]);

        $this->actingAs($cs)
            ->post(route('sales.update-status', $order), [
                'status' => 'dibatalkan',
                'reason' => 'Batal manual',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, $product->fresh()->stock_reserved);

        // Simulate late webhook cancellation via centralized handler
        app(\App\Services\OrderUpsertService::class)->handleMarketplaceCancellation(
            $order->fresh(),
            ['marketplace_status' => 'CANCELLED'],
            $cs->id,
            'api_webhook'
        );

        $this->assertSame(0, $product->fresh()->stock_reserved);
        $this->assertSame('dibatalkan', $order->fresh()->status_pesanan);
    }
}
