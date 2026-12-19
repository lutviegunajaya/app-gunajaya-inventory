<?php

namespace Tests\Feature\Ads;

use App\Jobs\SyncAdSpendJob;
use App\Models\Courier;
use App\Models\DailyStoreSummary;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Services\AdSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AdSpendSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_spend_syncs_proportionally_to_orders_on_ad_date(): void
    {
        $operator = User::factory()->create(['role' => 'operator_iklan', 'is_active' => true, 'must_change_password' => false]);
        $cs = User::factory()->create(['role' => 'cs', 'is_active' => true, 'must_change_password' => false]);
        $store = Store::create(['name' => 'Arshad Motor', 'platform' => 'shopee', 'is_active' => true]);
        $store->users()->attach($operator->id, ['role_context' => 'operator_iklan']);
        $courier = Courier::create(['official_name' => 'JNE', 'aliases' => ['jne'], 'pickup_sessions' => ['12:00', '16:00'], 'ready_before_minutes' => 60, 'is_active' => true]);

        $adDate = now('Asia/Jakarta')->subDay()->toDateString();

        $order1 = Order::create([
            'store_id' => $store->id,
            'cs_id' => $cs->id,
            'no_pesanan' => 'ORD-001',
            'tanggal' => $adDate,
            'order_date' => $adDate,
            'customer_name' => 'Budi',
            'nama_penerima' => 'Budi',
            'courier_id' => $courier->id,
            'warehouse_status' => 'menunggu_packing',
            'marketplace_status' => 'sedang_diproses',
            'pickup_session' => '12:00',
            'total_jual' => 100000,
            'total_hpp' => 50000,
            'platform_fee_pct_snapshot' => 22.5,
            'platform_fee_amount' => 22500,
            'marketplace_fixed_fee_snapshot' => 1250,
            'refund_fixed_fee_snapshot' => true,
            'packing_fee_snapshot' => 600,
            'ad_benchmark_pct_snapshot' => 11.0,
            'return_benchmark_pct_snapshot' => 9.0,
            'target_margin_pct_snapshot' => 13.0,
            'ad_cost_allocated' => 0,
            'is_ad_synced' => false,
            'return_loss_total' => 0,
            'net_profit' => 25650,
            'margin_pct' => 25.65,
            'warning_type' => 'low_margin',
        ]);

        Queue::fake();

        $response = $this->actingAs($operator)->post('/iklan/input', [
            'store_id' => $store->id,
            'ad_date' => $adDate,
            'spend' => 10000,
            'clicks' => 100,
            'ad_orders' => 5,
        ]);

        $response->assertRedirect();
        Queue::assertPushed(SyncAdSpendJob::class);

        // Execute sync synchronously to verify proportional allocation
        app(AdSyncService::class)->syncToOrders($store->id, $adDate);

        $order1->refresh();
        $this->assertTrue((bool) $order1->is_ad_synced);
        $this->assertEquals(10000.0, (float) $order1->ad_cost_allocated);
        $this->assertEquals(15650.0, (float) $order1->net_profit);
    }

    public function test_spend_without_orders_records_pure_deficit_in_daily_summary(): void
    {
        $operator = User::factory()->create(['role' => 'operator_iklan', 'is_active' => true, 'must_change_password' => false]);
        $store = Store::create(['name' => 'Abi Motor', 'platform' => 'shopee', 'is_active' => true]);
        $store->users()->attach($operator->id, ['role_context' => 'operator_iklan']);

        $adDate = now('Asia/Jakarta')->subDay()->toDateString();

        $service = app(AdSyncService::class);
        $service->saveAdCost([
            'store_id' => $store->id,
            'ad_date' => $adDate,
            'spend' => 250000,
        ], $operator, 'manual');

        $result = $service->syncToOrders($store->id, $adDate);

        $this->assertTrue($result['is_pure_deficit']);
        $this->assertEquals(250000.0, (float) $result['spend']);
        $this->assertEquals(0, $result['updated_orders']);
    }

    public function test_operator_cannot_submit_spend_for_unassigned_store(): void
    {
        $operator = User::factory()->create(['role' => 'operator_iklan', 'is_active' => true, 'must_change_password' => false]);
        $otherStore = Store::create(['name' => 'Gunajaya', 'platform' => 'tiktok_shop', 'is_active' => true]);

        $response = $this->actingAs($operator)->post('/iklan/input', [
            'store_id' => $otherStore->id,
            'ad_date' => now('Asia/Jakarta')->subDay()->toDateString(),
            'spend' => 100000,
        ]);

        $response->assertForbidden();
    }

    public function test_admin_and_operator_can_view_iklan_pages_with_ad_cost_data(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'must_change_password' => false]);
        $operator = User::factory()->create(['role' => 'operator_iklan', 'is_active' => true, 'must_change_password' => false]);
        $store = Store::create(['name' => 'Toko Iklan', 'platform' => 'shopee', 'is_active' => true]);
        $store->users()->attach($operator->id, ['role_context' => 'operator_iklan']);

        $adDate = now('Asia/Jakarta')->toDateString();

        app(AdSyncService::class)->saveAdCost([
            'store_id' => $store->id,
            'ad_date' => $adDate,
            'spend' => 150000,
        ], $operator, 'manual');

        $this->actingAs($admin)->get('/iklan')->assertOk();
        $this->actingAs($admin)->get('/iklan/dashboard')->assertOk();
        $this->actingAs($admin)->get('/iklan/rekap-toko')->assertOk();
        $this->actingAs($admin)->get('/iklan/laporan-mingguan')->assertOk();

        $this->actingAs($operator)->get('/iklan')->assertOk();
        $this->actingAs($operator)->get('/iklan/dashboard')->assertOk();
    }
}
