<?php

namespace Tests\Feature\Cache;

use App\Models\Courier;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\CacheInvalidationService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class DashboardAndReportCachingTest extends TestCase
{
    use RefreshDatabase;

    public function test_cache_invalidation_service_bumps_domain_versions(): void
    {
        Cache::flush();

        $service = app(CacheInvalidationService::class);

        $this->assertSame(1, $service->getVersion(CacheInvalidationService::DOMAIN_ORDERS));
        $this->assertSame(1, $service->getVersion(CacheInvalidationService::DOMAIN_ADS));

        $service->invalidateOrders();

        $this->assertSame(2, $service->getVersion(CacheInvalidationService::DOMAIN_ORDERS));
        $this->assertSame(1, $service->getVersion(CacheInvalidationService::DOMAIN_ADS));

        $service->invalidateAll();

        $this->assertSame(3, $service->getVersion(CacheInvalidationService::DOMAIN_ORDERS));
        $this->assertSame(2, $service->getVersion(CacheInvalidationService::DOMAIN_ADS));
        $this->assertSame(2, $service->getVersion(CacheInvalidationService::DOMAIN_STOCK));
        $this->assertSame(2, $service->getVersion(CacheInvalidationService::DOMAIN_RECONCILIATION));
    }

    public function test_admin_dashboard_caches_data_and_invalidates_on_order_mutation(): void
    {
        Cache::flush();

        $admin = User::factory()->create(['role' => 'admin']);
        $store = Store::create(['name' => 'Toko Test', 'platform' => 'shopee', 'is_active' => true]);
        $courier = Courier::create(['official_name' => 'JNE', 'is_active' => true]);
        $product = Product::create([
            'sku' => 'SKU-TEST-1',
            'name' => 'Produk Test',
            'hpp' => 10000,
            'stock_physical' => 50,
            'stock_reserved' => 0,
            'is_active' => true,
        ]);

        // 1. First request populates cache (0 orders)
        $response1 = $this->actingAs($admin)->get('/dashboard?period=today');
        $response1->assertOk();
        $props1 = $response1->viewData('page')['props'];

        // 2. Direct DB insert without invalidation should still return cached props
        Order::create([
            'no_pesanan' => 'ORD-DIRECT-1',
            'store_id' => $store->id,
            'courier_id' => $courier->id,
            'cs_id' => $admin->id,
            'tanggal' => now('Asia/Jakarta')->toDateString(),
            'nama_penerima' => 'Andi',
            'status_pesanan' => 'sedang_diproses',
            'status_gudang' => 'menunggu_packing',
            'total_jual' => 50000,
        ]);

        $response2 = $this->actingAs($admin)->get('/dashboard?period=today');
        $response2->assertOk();
        $props2 = $response2->viewData('page')['props'];
        $this->assertSame($props1['storeProfits'], $props2['storeProfits']);

        // 3. ?refresh=1 forces recalculation and reflects the new order
        $response3 = $this->actingAs($admin)->get('/dashboard?period=today&refresh=1');
        $response3->assertOk();
        $props3 = $response3->viewData('page')['props'];
        $this->assertNotSame($props1['storeProfits'], $props3['storeProfits']);

        // 4. Creating an order via OrderService automatically invalidates cache
        app(OrderService::class)->createOrder([
            'store_id' => $store->id,
            'courier_id' => $courier->id,
            'no_pesanan' => 'ORD-SVC-1',
            'nama_penerima' => 'Budi',
            'items' => [
                [
                    'product_id' => $product->id,
                    'qty' => 1,
                    'harga_jual_per_pcs' => 25000,
                ],
            ],
        ], $admin->id);

        $response4 = $this->actingAs($admin)->get('/dashboard?period=today');
        $response4->assertOk();
        $props4 = $response4->viewData('page')['props'];
        $this->assertNotSame($props3['storeProfits'], $props4['storeProfits']);
    }

    public function test_admin_financial_report_supports_refresh_parameter(): void
    {
        Cache::flush();

        $admin = User::factory()->create(['role' => 'admin']);
        $store = Store::create(['name' => 'Toko Test 2', 'platform' => 'shopee', 'is_active' => true]);
        $courier = Courier::create(['official_name' => 'J&T', 'is_active' => true]);
        $month = now('Asia/Jakarta')->format('Y-m');

        $response1 = $this->actingAs($admin)->get("/laporan/keuangan?month={$month}");
        $response1->assertOk();
        $props1 = $response1->viewData('page')['props'];

        Order::create([
            'no_pesanan' => 'ORD-DIRECT-2',
            'store_id' => $store->id,
            'courier_id' => $courier->id,
            'cs_id' => $admin->id,
            'tanggal' => now('Asia/Jakarta')->toDateString(),
            'nama_penerima' => 'Siti',
            'status_pesanan' => 'sedang_diproses',
            'status_gudang' => 'menunggu_packing',
            'total_jual' => 75000,
        ]);

        // Still cached
        $response2 = $this->actingAs($admin)->get("/laporan/keuangan?month={$month}");
        $response2->assertOk();
        $this->assertSame($props1['summary'], $response2->viewData('page')['props']['summary']);

        // Force refresh
        $response3 = $this->actingAs($admin)->get("/laporan/keuangan?month={$month}&refresh=1");
        $response3->assertOk();
        $this->assertNotSame($props1['summary'], $response3->viewData('page')['props']['summary']);
    }
}
