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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Module11FullReturnAndReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_partial_return_inspection_requires_evidence_for_unsellable_and_updates_stock_and_hpp_loss(): void
    {
        Storage::fake('public');

        $gudang = User::factory()->create(['role' => 'gudang', 'must_change_password' => false]);
        $cs = User::factory()->create(['role' => 'cs', 'must_change_password' => false]);
        $store = Store::create(['name' => 'Arshad Motor', 'platform' => 'shopee', 'is_active' => true]);
        $courier = Courier::create(['official_name' => 'JNE', 'aliases' => ['JNE'], 'pickup_sessions' => ['12:00'], 'ready_before_minutes' => 60, 'is_active' => true]);
        $location = Location::create(['code' => 'A-03-1', 'zone' => 'A', 'rack' => '03', 'level' => '1']);

        $productA = Product::create([
            'sku' => 'SKU-001',
            'name' => 'Kampas Rem Depan',
            'barcode' => 'BC-001',
            'hpp' => 25000,
            'stock_physical' => 10,
            'stock_reserved' => 0,
            'stock_min' => 2,
            'location_id' => $location->id,
            'is_active' => true,
        ]);

        $productB = Product::create([
            'sku' => 'SKU-022',
            'name' => 'Busi Iridium',
            'barcode' => 'BC-022',
            'hpp' => 40000,
            'stock_physical' => 5,
            'stock_reserved' => 0,
            'stock_min' => 2,
            'location_id' => $location->id,
            'is_active' => true,
        ]);

        $order = Order::create([
            'store_id' => $store->id,
            'cs_id' => $cs->id,
            'no_pesanan' => 'SP2412110018',
            'tanggal' => now()->toDateString(),
            'nama_penerima' => 'Budi',
            'courier_id' => $courier->id,
            'warehouse_status' => 'diterima_kurir',
            'marketplace_status' => 'retur',
            'total_price' => 150000,
            'total_hpp' => 105000,
            'packing_fee_snapshot' => 600,
        ]);

        $itemA = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $productA->id,
            'qty' => 1,
            'harga_jual_per_pcs' => 50000,
            'subtotal' => 50000,
            'hpp_snapshot' => 25000,
        ]);

        $itemB = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $productB->id,
            'qty' => 2,
            'harga_jual_per_pcs' => 50000,
            'subtotal' => 100000,
            'hpp_snapshot' => 40000,
        ]);

        $orderReturn = OrderReturn::create([
            'order_id' => $order->id,
            'reason' => 'Barang rusak atau alasan lain',
            'shipping_bearer' => 'seller',
            'return_shipping_cost' => 12000,
            'shipping_loss' => 12000,
            'is_shipping_cost_missing' => false,
            'condition' => 'pending',
        ]);

        // 1. Simpan draf tanpa bukti harus berhasil dan tidak mengubah stok
        $this->actingAs($gudang)
            ->post(route('warehouse.returns.store-inspection', $orderReturn), [
                'decision' => 'partial',
                'action' => 'draft',
                'notes' => 'Draf awal',
                'items' => [
                    ['order_item_id' => $itemA->id, 'qty_returned' => 1, 'condition' => 'sellable'],
                    ['order_item_id' => $itemB->id, 'qty_returned' => 1, 'condition' => 'unsellable'],
                ],
            ])
            ->assertRedirect();

        $this->assertEquals(10, $productA->fresh()->stock_physical);
        $this->assertNotNull($orderReturn->fresh()->draft_data);

        // 2. Konfirmasi tanpa bukti untuk item unsellable harus ditolak
        $this->actingAs($gudang)
            ->post(route('warehouse.returns.store-inspection', $orderReturn), [
                'decision' => 'partial',
                'action' => 'confirm',
                'items' => [
                    ['order_item_id' => $itemA->id, 'qty_returned' => 1, 'condition' => 'sellable'],
                    ['order_item_id' => $itemB->id, 'qty_returned' => 1, 'condition' => 'unsellable'],
                ],
            ])
            ->assertSessionHasErrors('evidences');

        // 3. Konfirmasi dengan bukti foto harus berhasil
        $this->actingAs($gudang)
            ->post(route('warehouse.returns.store-inspection', $orderReturn), [
                'decision' => 'partial',
                'action' => 'confirm',
                'notes' => 'Segel rusak, busi retak di keramik',
                'items' => [
                    ['order_item_id' => $itemA->id, 'qty_returned' => 1, 'condition' => 'sellable'],
                    ['order_item_id' => $itemB->id, 'qty_returned' => 1, 'condition' => 'unsellable'],
                ],
                'evidences' => [
                    UploadedFile::fake()->image('paket-dibuka.jpg'),
                ],
            ])
            ->assertRedirect(route('warehouse.returns.index'));

        $this->assertEquals(11, $productA->fresh()->stock_physical);
        $this->assertEquals(5, $productB->fresh()->stock_physical);
        $this->assertEquals('partial', $orderReturn->fresh()->condition);
        $this->assertEquals(80000.0, (float) $orderReturn->fresh()->hpp_loss);
        $this->assertEquals(92600.0, (float) $order->fresh()->return_loss_total);
    }

    public function test_admin_can_view_return_report_and_export_csv(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);

        $this->actingAs($admin)
            ->get(route('admin.return-report.index'))
            ->assertOk();

        $this->actingAs($admin)
            ->get(route('admin.return-report.export-csv'))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }
}
