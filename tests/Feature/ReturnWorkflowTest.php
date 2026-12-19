<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReturnWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $cs;
    private User $gudang;
    private Store $store;
    private Product $product;
    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cs = User::factory()->create(['role' => 'cs', 'is_active' => true, 'must_change_password' => false]);
        $this->gudang = User::factory()->create(['role' => 'gudang', 'is_active' => true, 'must_change_password' => false]);

        $this->store = Store::create(['name' => 'Abi Motor', 'platform' => 'shopee', 'is_active' => true]);
        UserStore::create(['user_id' => $this->cs->id, 'store_id' => $this->store->id, 'role_context' => 'cs']);

        $courier = Courier::create([
            'official_name' => 'J&T',
            'aliases' => ['JNT'],
            'pickup_sessions' => ['12:00'],
            'ready_before_minutes' => 60,
            'is_active' => true,
        ]);

        $location = Location::create(['code' => 'B-02-1', 'zone' => 'B', 'rack' => '02', 'level' => '1']);
        $this->product = Product::create([
            'sku' => 'SKU-RET-01',
            'name' => 'Spion Beat',
            'category' => 'Body',
            'barcode' => '8990001112223',
            'hpp' => 30000,
            'stock_physical' => 10,
            'stock_reserved' => 0,
            'stock_min' => 2,
            'location_id' => $location->id,
            'unit' => 'pcs',
            'is_active' => true,
        ]);

        $this->order = Order::create([
            'store_id' => $this->store->id,
            'cs_id' => $this->cs->id,
            'courier_id' => $courier->id,
            'no_pesanan' => 'RET-ORDER-001',
            'tanggal' => now()->toDateString(),
            'nama_penerima' => 'Andi',
            'status_gudang' => 'diterima_kurir',
            'status_pesanan' => 'sedang_dikirim',
            'pickup_session' => '12:00',
            'total_jual' => 70000,
            'total_hpp' => 30000,
            'platform_fee_pct_snapshot' => 22.5,
            'platform_fee_amount' => 15750,
            'marketplace_fixed_fee_snapshot' => 1250,
            'refund_fixed_fee_snapshot' => true,
            'packing_fee_snapshot' => 600,
            'ad_benchmark_pct_snapshot' => 11,
            'return_benchmark_pct_snapshot' => 9,
            'target_margin_pct_snapshot' => 13,
            'net_profit' => 22400,
            'margin_pct' => 32,
            'warning_type' => 'low_margin',
        ]);

        OrderItem::create([
            'order_id' => $this->order->id,
            'product_id' => $this->product->id,
            'qty' => 2,
            'harga_jual_per_pcs' => 35000,
            'hpp_snapshot' => 15000,
            'subtotal' => 70000,
        ]);
    }

    public function test_warehouse_confirm_sellable_return_restores_stock_and_calculates_packing_loss(): void
    {
        $return = OrderReturn::create([
            'order_id' => $this->order->id,
            'reason' => 'Salah kirim variasi',
            'has_marketplace_tag' => false,
            'shipping_bearer' => 'seller',
            'return_shipping_cost' => 10000,
            'is_shipping_cost_missing' => false,
            'condition' => 'pending',
            'packing_loss' => 600,
            'shipping_loss' => 10000,
            'hpp_loss' => 0,
        ]);

        $this->actingAs($this->gudang)
            ->get('/gudang/retur-masuk')
            ->assertOk();

        $this->actingAs($this->gudang)
            ->post("/gudang/retur-masuk/{$return->id}/konfirmasi", ['condition' => 'sellable'])
            ->assertRedirect();

        $this->assertEquals(12, $this->product->fresh()->stock_physical);
        $this->assertEquals('sellable', $return->fresh()->condition);
        $this->assertEquals(10600, (float) $this->order->fresh()->return_loss_total);
        $this->assertEquals(-10600, (float) $this->order->fresh()->net_profit);
    }

    public function test_warehouse_confirm_unsellable_return_includes_hpp_loss_without_restoring_stock(): void
    {
        $return = OrderReturn::create([
            'order_id' => $this->order->id,
            'reason' => 'Barang rusak',
            'has_marketplace_tag' => true,
            'shipping_bearer' => 'marketplace',
            'return_shipping_cost' => null,
            'is_shipping_cost_missing' => false,
            'condition' => 'pending',
            'packing_loss' => 600,
            'shipping_loss' => 0,
            'hpp_loss' => 0,
        ]);

        $this->actingAs($this->gudang)
            ->post("/gudang/retur-masuk/{$return->id}/konfirmasi", ['condition' => 'unsellable'])
            ->assertRedirect();

        $this->assertEquals(10, $this->product->fresh()->stock_physical);
        $this->assertEquals('unsellable', $return->fresh()->condition);
        $this->assertEquals(30600, (float) $this->order->fresh()->return_loss_total);
        $this->assertEquals(-30600, (float) $this->order->fresh()->net_profit);
    }
}
