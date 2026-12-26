<?php

namespace Tests\Feature;

use App\Models\AdCost;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BulkDeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_bulk_delete_requires_admin_and_protects_active_orders(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $cs = User::factory()->create(['role' => 'cs', 'is_active' => true]);
        $store = Store::create(['name' => 'Toko A', 'platform' => 'shopee', 'is_active' => true]);

        $deletable = Product::create([
            'sku' => 'SKU-DEL-1',
            'name' => 'Produk Hapus',
            'hpp' => 10000,
            'harga_jual' => 20000,
            'stock_physical' => 10,
            'stock_reserved' => 0,
            'is_active' => true,
        ]);

        $activeOrderProduct = Product::create([
            'sku' => 'SKU-ACT-1',
            'name' => 'Produk Aktif',
            'hpp' => 10000,
            'harga_jual' => 20000,
            'stock_physical' => 10,
            'stock_reserved' => 2,
            'is_active' => true,
        ]);

        $activeOrder = Order::create([
            'no_pesanan' => 'ORD-ACT-001',
            'store_id' => $store->id,
            'cs_id' => $cs->id,
            'tanggal' => now()->toDateString(),
            'status_gudang' => 'menunggu_packing',
            'status_pesanan' => 'sedang_diproses',
            'nama_penerima' => 'Pelanggan Test',
            'total_jual' => 40000,
            'total_hpp' => 20000,
        ]);

        OrderItem::create([
            'order_id' => $activeOrder->id,
            'product_id' => $activeOrderProduct->id,
            'qty' => 2,
            'hpp_snapshot' => 10000,
            'harga_jual_per_pcs' => 20000,
            'subtotal' => 40000,
        ]);

        $this->actingAs($cs)
            ->post('/produk/hapus-massal', ['product_ids' => [$deletable->id]])
            ->assertForbidden();

        $this->actingAs($admin)
            ->post('/produk/hapus-massal', ['product_ids' => [$deletable->id, $activeOrderProduct->id]])
            ->assertRedirect();

        $this->assertSoftDeleted('products', ['id' => $deletable->id]);
        $this->assertDatabaseHas('products', ['id' => $activeOrderProduct->id, 'deleted_at' => null]);
    }

    public function test_sales_bulk_delete_enforces_rbac_and_restores_stock(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $cs = User::factory()->create(['role' => 'cs', 'is_active' => true]);
        $gudang = User::factory()->create(['role' => 'gudang', 'is_active' => true]);
        $store = Store::create(['name' => 'Toko B', 'platform' => 'tiktok', 'is_active' => true]);
        $otherStore = Store::create(['name' => 'Toko C', 'platform' => 'shopee', 'is_active' => true]);
        $cs->stores()->attach($store->id, ['role_context' => 'cs']);

        $product = Product::create([
            'sku' => 'SKU-ORD-1',
            'name' => 'Produk Order',
            'hpp' => 5000,
            'harga_jual' => 15000,
            'stock_physical' => 20,
            'stock_reserved' => 3,
            'is_active' => true,
        ]);

        $csOrder = Order::create([
            'no_pesanan' => 'ORD-CS-001',
            'store_id' => $store->id,
            'cs_id' => $cs->id,
            'tanggal' => now()->toDateString(),
            'status_gudang' => 'menunggu_packing',
            'status_pesanan' => 'sedang_diproses',
            'nama_penerima' => 'Pelanggan CS',
            'total_jual' => 45000,
            'total_hpp' => 15000,
        ]);

        OrderItem::create([
            'order_id' => $csOrder->id,
            'product_id' => $product->id,
            'qty' => 3,
            'hpp_snapshot' => 5000,
            'harga_jual_per_pcs' => 15000,
            'subtotal' => 45000,
        ]);

        $otherOrder = Order::create([
            'no_pesanan' => 'ORD-OTH-001',
            'store_id' => $otherStore->id,
            'cs_id' => $admin->id,
            'tanggal' => now()->toDateString(),
            'status_gudang' => 'menunggu_packing',
            'status_pesanan' => 'sedang_diproses',
            'nama_penerima' => 'Pelanggan Lain',
            'total_jual' => 15000,
            'total_hpp' => 5000,
        ]);

        $this->actingAs($gudang)
            ->post('/penjualan/hapus-massal', ['order_ids' => [$csOrder->id]])
            ->assertForbidden();

        $this->actingAs($cs)
            ->post('/penjualan/hapus-massal', ['order_ids' => [$otherOrder->id]])
            ->assertForbidden();

        $this->actingAs($cs)
            ->post('/penjualan/hapus-massal', ['order_ids' => [$csOrder->id]])
            ->assertRedirect();

        $this->assertDatabaseMissing('orders', ['id' => $csOrder->id]);
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock_reserved' => 0,
            'stock_physical' => 20,
        ]);
        $this->assertTrue(
            StockMovement::where('product_id', $product->id)
                ->where('reference_id', $csOrder->id)
                ->exists()
        );
    }

    public function test_ads_bulk_delete_enforces_rbac_and_store_scoping(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $operator = User::factory()->create(['role' => 'operator_iklan', 'is_active' => true]);
        $cs = User::factory()->create(['role' => 'cs', 'is_active' => true]);

        $store1 = Store::create(['name' => 'Toko Iklan 1', 'platform' => 'shopee', 'is_active' => true]);
        $store2 = Store::create(['name' => 'Toko Iklan 2', 'platform' => 'tiktok', 'is_active' => true]);
        $operator->stores()->attach($store1->id, ['role_context' => 'operator_iklan']);

        $ad1 = AdCost::create([
            'store_id' => $store1->id,
            'user_id' => $operator->id,
            'ad_date' => now()->toDateString(),
            'input_date' => now()->toDateString(),
            'spend' => 100000,
            'clicks' => 50,
            'ad_orders' => 5,
            'created_by' => $operator->id,
        ]);

        $ad2 = AdCost::create([
            'store_id' => $store2->id,
            'user_id' => $admin->id,
            'ad_date' => now()->toDateString(),
            'input_date' => now()->toDateString(),
            'spend' => 200000,
            'clicks' => 80,
            'ad_orders' => 8,
            'created_by' => $admin->id,
        ]);

        $this->actingAs($cs)
            ->post('/iklan/hapus-massal', ['ad_cost_ids' => [$ad1->id]])
            ->assertForbidden();

        $this->actingAs($operator)
            ->post('/iklan/hapus-massal', ['ad_cost_ids' => [$ad2->id]])
            ->assertForbidden();

        $this->actingAs($operator)
            ->post('/iklan/hapus-massal', ['ad_cost_ids' => [$ad1->id]])
            ->assertRedirect();

        $this->assertDatabaseMissing('ad_costs', ['id' => $ad1->id]);
        $this->assertDatabaseHas('ad_costs', ['id' => $ad2->id]);
    }
}
