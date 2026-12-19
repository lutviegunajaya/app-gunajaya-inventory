<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseQueueAndPackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_picking_list_accumulates_by_rack_and_excludes_cancelled_orders(): void
    {
        $gudang = User::factory()->create(['role' => 'gudang', 'must_change_password' => false]);
        $cs = User::factory()->create(['role' => 'cs', 'must_change_password' => false]);
        $store = Store::create(['name' => 'Arshad Motor', 'platform' => 'shopee', 'is_active' => true]);
        $courier = Courier::create([
            'official_name' => 'SPX',
            'aliases' => ['SPX Express'],
            'pickup_sessions' => ['12:00', '16:00'],
            'ready_before_minutes' => 60,
            'is_active' => true,
        ]);

        $locA = Location::create(['code' => 'A-03-2', 'zone' => 'A', 'rack' => '03', 'level' => '2']);
        $locB = Location::create(['code' => 'B-01-1', 'zone' => 'B', 'rack' => '01', 'level' => '1']);

        $prodA = Product::create([
            'sku' => 'SKU-001',
            'name' => 'Kampas Rem',
            'barcode' => '899001',
            'hpp' => 10000,
            'stock_physical' => 20,
            'stock_reserved' => 3,
            'stock_min' => 5,
            'location_id' => $locA->id,
            'unit' => 'pcs',
            'is_active' => true,
        ]);

        $prodB = Product::create([
            'sku' => 'SKU-014',
            'name' => 'Busi Iridium',
            'barcode' => '899014',
            'hpp' => 15000,
            'stock_physical' => 20,
            'stock_reserved' => 1,
            'stock_min' => 5,
            'location_id' => $locB->id,
            'unit' => 'pcs',
            'is_active' => true,
        ]);

        $order1 = Order::create([
            'store_id' => $store->id,
            'cs_id' => $cs->id,
            'courier_id' => $courier->id,
            'no_pesanan' => '2412160001',
            'tanggal' => '2026-12-19',
            'nama_penerima' => 'Budi',
            'status_gudang' => 'menunggu_packing',
            'status_pesanan' => 'sedang_diproses',
            'pickup_session' => '16:00',
            'total_jual' => 50000,
            'total_hpp' => 20000,
        ]);
        OrderItem::create([
            'order_id' => $order1->id,
            'product_id' => $prodA->id,
            'qty' => 2,
            'harga_jual_per_pcs' => 25000,
            'hpp_snapshot' => 10000,
            'subtotal' => 50000,
        ]);

        $order2 = Order::create([
            'store_id' => $store->id,
            'cs_id' => $cs->id,
            'courier_id' => $courier->id,
            'no_pesanan' => '2412160002',
            'tanggal' => '2026-12-19',
            'nama_penerima' => 'Ani',
            'status_gudang' => 'menunggu_packing',
            'status_pesanan' => 'dibatalkan',
            'pickup_session' => '16:00',
            'total_jual' => 30000,
            'total_hpp' => 15000,
        ]);
        OrderItem::create([
            'order_id' => $order2->id,
            'product_id' => $prodB->id,
            'qty' => 1,
            'harga_jual_per_pcs' => 30000,
            'hpp_snapshot' => 15000,
            'subtotal' => 30000,
        ]);

        $response = $this->actingAs($gudang)->postJson('/gudang/antrean/rincian-barang', [
            'order_ids' => [$order1->id, $order2->id],
        ]);

        $response->assertOk()
            ->assertJsonPath('summary.order_count', 1)
            ->assertJsonPath('summary.total_pcs', 2)
            ->assertJsonPath('items.0.sku', 'SKU-001');
    }

    public function test_gudang_can_start_packing_scan_items_and_complete_packing(): void
    {
        $gudang = User::factory()->create(['role' => 'gudang', 'must_change_password' => false]);
        $cs = User::factory()->create(['role' => 'cs', 'must_change_password' => false]);
        $store = Store::create(['name' => 'Abi Motor', 'platform' => 'shopee', 'is_active' => true]);
        $courier = Courier::create([
            'official_name' => 'J&T',
            'aliases' => [],
            'pickup_sessions' => ['12:00'],
            'ready_before_minutes' => 60,
            'is_active' => true,
        ]);

        $product = Product::create([
            'sku' => 'SKU-001',
            'name' => 'Kampas Rem',
            'barcode' => '899001',
            'hpp' => 10000,
            'stock_physical' => 10,
            'stock_reserved' => 2,
            'stock_min' => 2,
            'unit' => 'pcs',
            'is_active' => true,
        ]);

        $order = Order::create([
            'store_id' => $store->id,
            'cs_id' => $cs->id,
            'courier_id' => $courier->id,
            'no_pesanan' => '5810099221',
            'tanggal' => '2026-12-19',
            'nama_penerima' => 'Siti',
            'status_gudang' => 'menunggu_packing',
            'status_pesanan' => 'sedang_diproses',
            'pickup_session' => '12:00',
            'total_jual' => 40000,
            'total_hpp' => 20000,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'qty' => 2,
            'harga_jual_per_pcs' => 20000,
            'hpp_snapshot' => 10000,
            'subtotal' => 40000,
        ]);

        // Start packing
        $this->actingAs($gudang)
            ->post('/gudang/antrean/mulai-packing', ['order_ids' => [$order->id]])
            ->assertRedirect();

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status_gudang' => 'proses_packing',
        ]);

        // Wrong item scan
        $this->actingAs($gudang)
            ->postJson("/gudang/antrean/{$order->id}/scan", ['code' => 'SKU-999'])
            ->assertStatus(422)
            ->assertJsonPath('error_type', 'wrong_item');

        // Valid scans (2 pcs)
        $this->actingAs($gudang)
            ->postJson("/gudang/antrean/{$order->id}/scan", ['code' => '899001'])
            ->assertOk()
            ->assertJsonPath('scanned_qty', 1);

        $this->actingAs($gudang)
            ->postJson("/gudang/antrean/{$order->id}/scan", ['code' => 'SKU-001'])
            ->assertOk()
            ->assertJsonPath('scanned_qty', 2);

        // Excess scan
        $this->actingAs($gudang)
            ->postJson("/gudang/antrean/{$order->id}/scan", ['code' => 'SKU-001'])
            ->assertStatus(422)
            ->assertJsonPath('error_type', 'excess_qty');

        // Complete packing with tracking number
        $this->actingAs($gudang)
            ->post("/gudang/antrean/{$order->id}/selesai-packing", ['no_resi' => 'JT123456789'])
            ->assertRedirect('/gudang/antrean');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'no_resi' => 'JT123456789',
            'status_gudang' => 'proses_packing',
        ]);
    }
}
