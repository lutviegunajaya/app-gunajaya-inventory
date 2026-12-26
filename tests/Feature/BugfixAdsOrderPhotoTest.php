<?php

namespace Tests\Feature;

use App\Models\AdCost;
use App\Models\Courier;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BugfixAdsOrderPhotoTest extends TestCase
{
    use RefreshDatabase;

    public function test_iklan_page_computes_net_gmv_and_roas_from_completed_orders(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $cs = User::factory()->create([
            'role' => 'cs',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $store = Store::create([
            'name' => 'Toko Utama',
            'platform' => 'shopee',
            'is_active' => true,
        ]);
        $courier = Courier::create([
            'official_name' => 'JNE',
            'aliases' => ['jne'],
            'pickup_sessions' => ['12:00'],
            'ready_before_minutes' => 60,
            'is_active' => true,
        ]);

        $date = '2026-04-03';

        Order::create([
            'store_id' => $store->id,
            'cs_id' => $cs->id,
            'no_pesanan' => 'ORD-20260403-0001',
            'tanggal' => $date,
            'nama_penerima' => 'Budi',
            'courier_id' => $courier->id,
            'status_pesanan' => 'pesanan_selesai',
            'total_jual' => 530000,
            'total_hpp' => 270000,
            'platform_fee_pct_snapshot' => 0,
            'platform_fee_amount' => 0,
            'marketplace_fixed_fee_snapshot' => 0,
            'packing_fee_snapshot' => 0,
            'ad_cost_allocated' => 50000,
            'is_ad_synced' => true,
            'return_loss_total' => 0,
            'net_profit' => 210000,
            'margin_pct' => 39.62,
        ]);

        AdCost::create([
            'store_id' => $store->id,
            'ad_date' => $date,
            'input_date' => $date,
            'spend' => 50000,
            'clicks' => 100,
            'ad_orders' => 1,
            'source' => 'manual',
            'user_id' => $admin->id,
        ]);

        $response = $this->actingAs($admin)->get('/iklan?ad_date=' . $date);

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Ads/Index')
            ->where('rows.0.net_gmv', 530000)
            ->where('rows.0.spend', 50000)
            ->where('rows.0.roas_real', 10.6)
            ->where('summary.total_roas', 10.6)
        );
    }

    public function test_order_detail_dynamically_allocates_ad_cost_and_updates_net_profit(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $cs = User::factory()->create([
            'role' => 'cs',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $store = Store::create([
            'name' => 'Toko Utama',
            'platform' => 'shopee',
            'is_active' => true,
        ]);
        $courier = Courier::create([
            'official_name' => 'JNE',
            'aliases' => ['jne'],
            'pickup_sessions' => ['12:00'],
            'ready_before_minutes' => 60,
            'is_active' => true,
        ]);

        $date = '2026-04-03';

        $order = Order::create([
            'store_id' => $store->id,
            'cs_id' => $cs->id,
            'no_pesanan' => 'ORD-20260403-0001',
            'tanggal' => $date,
            'nama_penerima' => 'Budi',
            'courier_id' => $courier->id,
            'status_pesanan' => 'pesanan_selesai',
            'total_jual' => 530000,
            'total_hpp' => 270000,
            'platform_fee_pct_snapshot' => 0,
            'platform_fee_amount' => 0,
            'marketplace_fixed_fee_snapshot' => 0,
            'packing_fee_snapshot' => 0,
            'ad_cost_allocated' => 0,
            'is_ad_synced' => false,
            'return_loss_total' => 0,
            'net_profit' => 260000,
            'margin_pct' => 49.06,
        ]);

        AdCost::create([
            'store_id' => $store->id,
            'ad_date' => $date,
            'input_date' => $date,
            'spend' => 50000,
            'clicks' => 100,
            'ad_orders' => 1,
            'source' => 'manual',
            'user_id' => $admin->id,
        ]);

        $response = $this->actingAs($admin)->getJson('/penjualan/' . $order->id . '/rincian');

        $response->assertOk()
            ->assertJsonPath('order.ad_cost_allocated', 50000)
            ->assertJsonPath('order.is_ad_synced', true)
            ->assertJsonPath('order.net_profit', 210000);
    }

    public function test_product_photo_upload_stores_on_public_disk_and_returns_relative_storage_url(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $file = UploadedFile::fake()->image('produk.jpg', 300, 300);

        $response = $this->actingAs($admin)->post('/produk', [
            'sku' => 'SKU-PHOTO-001',
            'name' => 'Produk Dengan Foto',
            'category' => 'Umum',
            'hpp' => 10000,
            'stock_min' => 5,
            'is_active' => true,
            'photo' => $file,
        ]);

        $response->assertRedirect();

        $product = Product::where('sku', 'SKU-PHOTO-001')->firstOrFail();
        $this->assertNotNull($product->photo_path);
        Storage::disk('public')->assertExists($product->photo_path);

        $indexResponse = $this->actingAs($admin)->get('/produk');
        $indexResponse->assertOk();
        $indexResponse->assertInertia(fn ($page) => $page
            ->component('Products/Index')
            ->where('products.data.0.photo_url', '/storage/' . $product->photo_path)
        );
    }
}
