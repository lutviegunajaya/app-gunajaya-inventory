<?php

namespace Tests\Feature;

use App\Models\AdCost;
use App\Models\AuditLog;
use App\Models\Courier;
use App\Models\FeeSetting;
use App\Models\HandoverLog;
use App\Models\HppHistory;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Module10DashboardAndReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $cs1;
    private User $cs2;
    private User $gudang;
    private User $adsOp;
    private Store $store1;
    private Store $store2;
    private Courier $courier;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Lutvie', 'is_active' => true, 'must_change_password' => false]);
        $this->cs1 = User::factory()->create(['role' => 'cs', 'name' => 'Agung', 'is_active' => true, 'must_change_password' => false]);
        $this->cs2 = User::factory()->create(['role' => 'cs', 'name' => 'Sari', 'is_active' => true, 'must_change_password' => false]);
        $this->gudang = User::factory()->create(['role' => 'gudang', 'name' => 'Budi', 'is_active' => true, 'must_change_password' => false]);
        $this->adsOp = User::factory()->create(['role' => 'operator_iklan', 'name' => 'Dewi', 'is_active' => true, 'must_change_password' => false]);

        $this->store1 = Store::create(['name' => 'Arshad Motor', 'platform' => 'shopee', 'is_active' => true]);
        $this->store2 = Store::create(['name' => 'Sinar Motor', 'platform' => 'tiktok_shop', 'is_active' => true]);

        UserStore::create(['user_id' => $this->cs1->id, 'store_id' => $this->store1->id, 'role_context' => 'cs']);
        UserStore::create(['user_id' => $this->cs2->id, 'store_id' => $this->store2->id, 'role_context' => 'cs']);
        UserStore::create(['user_id' => $this->adsOp->id, 'store_id' => $this->store1->id, 'role_context' => 'operator_iklan']);

        FeeSetting::create([
            'store_id' => null,
            'marketplace_fixed_fee' => 1250,
            'refund_fixed_fee_on_return' => true,
            'packing_fee' => 600,
            'platform_fee_pct' => 22.5,
            'ad_benchmark_pct' => 11.0,
            'return_benchmark_pct' => 9.0,
            'target_margin_pct' => 13.0,
            'wholesale_hpp_limit' => 2000,
            'effective_from' => now()->subMonth()->toDateString(),
            'created_by' => $this->admin->id,
        ]);

        $this->courier = Courier::create([
            'official_name' => 'SPX',
            'aliases' => ['Shopee Express'],
            'pickup_sessions' => ['12:00', '16:00'],
            'ready_before_minutes' => 60,
            'is_active' => true,
        ]);

        $location = Location::create(['code' => 'A-01-1', 'zone' => 'A', 'rack' => '01', 'level' => '1']);
        $this->product = Product::create([
            'sku' => 'SKU-M10-01',
            'name' => 'Kampas Rem Depan',
            'category' => 'Rem',
            'barcode' => '8991002003001',
            'hpp' => 50000,
            'stock_physical' => 10,
            'stock_reserved' => 1,
            'stock_min' => 3,
            'location_id' => $location->id,
            'unit' => 'pcs',
            'is_active' => true,
        ]);

        HppHistory::create([
            'product_id' => $this->product->id,
            'old_hpp' => 45000,
            'new_hpp' => 50000,
            'source' => 'manual',
            'status' => 'applied',
            'recorded_by' => $this->admin->id,
            'applied_by' => $this->admin->id,
            'applied_at' => now(),
        ]);
    }

    public function test_admin_dashboard_computes_net_profit_inventory_active_hpp_and_pure_ad_deficit(): void
    {
        $today = now('Asia/Jakarta')->toDateString();

        // Order 1 (store1, pesanan_selesai): total_jual 100.000, HPP snapshot 45.000 (active HPP is 50.000!),
        // platform 22.500, fixed 1.250, packing 600, ad 0 => net_profit = 30.650
        $o1 = Order::create([
            'store_id' => $this->store1->id,
            'cs_id' => $this->cs1->id,
            'courier_id' => $this->courier->id,
            'no_pesanan' => 'M10-001',
            'tanggal' => $today,
            'nama_penerima' => 'Pembeli 1',
            'status_gudang' => 'diterima_kurir',
            'status_pesanan' => 'pesanan_selesai',
            'pickup_session' => '12:00',
            'total_jual' => 100000,
            'total_hpp' => 45000,
            'platform_fee_pct_snapshot' => 22.5,
            'platform_fee_amount' => 22500,
            'marketplace_fixed_fee_snapshot' => 1250,
            'refund_fixed_fee_snapshot' => true,
            'packing_fee_snapshot' => 600,
            'ad_benchmark_pct_snapshot' => 11,
            'return_benchmark_pct_snapshot' => 9,
            'target_margin_pct_snapshot' => 13,
            'ad_cost_allocated' => 0,
            'is_ad_synced' => false,
            'return_loss_total' => 0,
            'net_profit' => 30650,
            'margin_pct' => 30.65,
            'warning_type' => 'low_margin',
        ]);
        OrderItem::create([
            'order_id' => $o1->id,
            'product_id' => $this->product->id,
            'qty' => 1,
            'harga_jual_per_pcs' => 100000,
            'hpp_snapshot' => 45000,
            'subtotal' => 100000,
        ]);

        // Order 2 (store2, dibatalkan): must be excluded from GMV & profit
        Order::create([
            'store_id' => $this->store2->id,
            'cs_id' => $this->cs2->id,
            'courier_id' => $this->courier->id,
            'no_pesanan' => 'M10-002',
            'tanggal' => $today,
            'nama_penerima' => 'Pembeli Batal',
            'status_gudang' => 'menunggu_packing',
            'status_pesanan' => 'dibatalkan',
            'total_jual' => 200000,
            'total_hpp' => 50000,
            'net_profit' => 0,
        ]);

        // Pure ad deficit on store1 yesterday (0 orders yesterday, spend 10.000)
        $yesterday = now('Asia/Jakarta')->subDay()->toDateString();
        AdCost::create([
            'store_id' => $this->store1->id,
            'ad_date' => $yesterday,
            'input_date' => $today,
            'spend' => 10000,
            'clicks' => 20,
            'ad_orders' => 0,
            'source' => 'manual',
            'user_id' => $this->adsOp->id,
        ]);

        $response = $this->actingAs($this->admin)->get('/dashboard?period=month');

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Dashboard')
            ->where('summary.net_gmv', 100000)
            ->where('summary.total_hpp', 45000)
            ->where('summary.ad_spend', 10000)
            // 30650 - 10000 pure deficit = 20650
            ->where('summary.net_profit', 20650)
            ->where('summary.is_final', false)
            // Inventory value uses active HPP (50.000) * stock_physical (10) = 500.000 (NOT snapshot 45.000)
            ->where('inventoryValue.total_value', 500000)
            ->where('inventoryValue.active_sku_count', 1)
        );

        // Export summary logs to audit_logs
        $exportResponse = $this->actingAs($this->admin)->get('/dashboard/ekspor?period=month&format=csv');
        $exportResponse->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->admin->id,
            'action' => 'ekspor_dashboard_admin',
        ]);
    }

    public function test_cs_dashboard_and_store_report_scope_only_assigned_stores_and_flag_missing_return_shipping(): void
    {
        $today = now('Asia/Jakarta')->toDateString();

        // Store 1 (owned by cs1): 1 completed order, 1 return order with missing shipping cost
        Order::create([
            'store_id' => $this->store1->id,
            'cs_id' => $this->cs1->id,
            'courier_id' => $this->courier->id,
            'no_pesanan' => 'CS1-OK',
            'tanggal' => $today,
            'nama_penerima' => 'Pelanggan 1',
            'status_gudang' => 'diterima_kurir',
            'status_pesanan' => 'pesanan_selesai',
            'total_jual' => 120000,
            'total_hpp' => 50000,
            'platform_fee_pct_snapshot' => 22.5,
            'platform_fee_amount' => 27000,
            'marketplace_fixed_fee_snapshot' => 1250,
            'packing_fee_snapshot' => 600,
            'net_profit' => 41150,
            'margin_pct' => 34.29,
        ]);

        $retOrder = Order::create([
            'store_id' => $this->store1->id,
            'cs_id' => $this->cs1->id,
            'courier_id' => $this->courier->id,
            'no_pesanan' => 'CS1-RET',
            'tanggal' => $today,
            'nama_penerima' => 'Pelanggan Retur',
            'status_gudang' => 'diterima_kurir',
            'status_pesanan' => 'retur',
            'total_jual' => 80000,
            'total_hpp' => 40000,
            'packing_fee_snapshot' => 600,
            'return_loss_total' => 600,
            'net_profit' => -600,
            'margin_pct' => 0,
        ]);

        OrderReturn::create([
            'order_id' => $retOrder->id,
            'reason' => 'Salah kirim variasi atau ukuran',
            'has_marketplace_tag' => false,
            'shipping_bearer' => 'seller',
            'return_shipping_cost' => null,
            'is_shipping_cost_missing' => true,
            'condition' => 'sellable',
            'hpp_loss' => 0,
            'packing_loss' => 600,
            'shipping_loss' => 0,
        ]);

        // Store 2 (owned by cs2): cs1 MUST NOT see this
        Order::create([
            'store_id' => $this->store2->id,
            'cs_id' => $this->cs2->id,
            'courier_id' => $this->courier->id,
            'no_pesanan' => 'CS2-OTHER',
            'tanggal' => $today,
            'nama_penerima' => 'Pelanggan Toko Lain',
            'status_gudang' => 'menunggu_packing',
            'status_pesanan' => 'sedang_diproses',
            'total_jual' => 999000,
            'total_hpp' => 100000,
            'net_profit' => 600000,
        ]);

        $this->actingAs($this->cs1)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('CS/Dashboard')
                ->where('assignedStoreCount', 1)
                ->where('todaySummary.orders_count', 2)
                ->where('todaySummary.net_gmv', 120000)
                ->has('perStore', 1)
            );

        $this->actingAs($this->cs1)
            ->get('/laporan/toko')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('CS/StoreReport')
                ->where('summary.net_gmv', 120000)
                ->where('summary.profit_completed', 41150)
                ->where('summary.return_ratio_pct', 50)
                ->where('summary.missing_shipping_cost_count', 1)
                ->has('stores', 1)
                ->has('returnByReason', 1)
            );
    }

    public function test_warehouse_dashboard_hides_selling_price_and_profit_and_shows_queue_counts(): void
    {
        $today = now('Asia/Jakarta')->toDateString();

        Order::create([
            'store_id' => $this->store1->id,
            'cs_id' => $this->cs1->id,
            'courier_id' => $this->courier->id,
            'no_pesanan' => 'WH-001',
            'tanggal' => $today,
            'nama_penerima' => 'Budi',
            'status_gudang' => 'menunggu_packing',
            'status_pesanan' => 'sedang_diproses',
            'pickup_session' => '16:00',
            'total_jual' => 150000,
            'net_profit' => 50000,
        ]);

        $handedOrder = Order::create([
            'store_id' => $this->store1->id,
            'cs_id' => $this->cs1->id,
            'courier_id' => $this->courier->id,
            'no_pesanan' => 'WH-002',
            'tanggal' => $today,
            'nama_penerima' => 'Ani',
            'status_gudang' => 'diterima_kurir',
            'status_pesanan' => 'sedang_dikirim',
            'pickup_session' => '12:00',
            'total_jual' => 250000,
            'net_profit' => 90000,
        ]);

        HandoverLog::create([
            'order_id' => $handedOrder->id,
            'courier_id' => $this->courier->id,
            'pickup_session' => '12:00',
            'handover_date' => $today,
            'method' => 'scan',
            'user_id' => $this->gudang->id,
        ]);

        $response = $this->actingAs($this->gudang)->get('/dashboard');

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Warehouse/Dashboard')
            ->where('counts.menunggu_packing', 1)
            ->where('counts.proses_packing', 0)
            ->where('counts.diterima_kurir', 1)
            ->missing('summary.net_gmv')
            ->missing('summary.net_profit')
        );

        // Ensure no selling price or net profit numbers leak into rendered Inertia payload
        $content = $response->getContent();
        $this->assertStringNotContainsString('150000', (string) $content);
        $this->assertStringNotContainsString('90000', (string) $content);
    }

    public function test_admin_financial_and_audit_report_separates_completed_vs_in_transit_profit_and_enforces_rbac(): void
    {
        $today = now('Asia/Jakarta')->toDateString();

        Order::create([
            'store_id' => $this->store1->id,
            'cs_id' => $this->cs1->id,
            'courier_id' => $this->courier->id,
            'no_pesanan' => 'FIN-DONE',
            'tanggal' => $today,
            'nama_penerima' => 'Selesai',
            'status_gudang' => 'diterima_kurir',
            'status_pesanan' => 'pesanan_selesai',
            'total_jual' => 100000,
            'total_hpp' => 50000,
            'platform_fee_amount' => 22500,
            'marketplace_fixed_fee_snapshot' => 1250,
            'packing_fee_snapshot' => 600,
            'net_profit' => 25650,
        ]);

        Order::create([
            'store_id' => $this->store2->id,
            'cs_id' => $this->cs2->id,
            'courier_id' => $this->courier->id,
            'no_pesanan' => 'FIN-TRANSIT',
            'tanggal' => $today,
            'nama_penerima' => 'Kirim',
            'status_gudang' => 'diterima_kurir',
            'status_pesanan' => 'sedang_dikirim',
            'total_jual' => 200000,
            'total_hpp' => 100000,
            'platform_fee_amount' => 45000,
            'marketplace_fixed_fee_snapshot' => 1250,
            'packing_fee_snapshot' => 600,
            'net_profit' => 53150,
        ]);

        AuditLog::create([
            'user_id' => $this->admin->id,
            'action' => 'fee_setting.updated',
            'table_name' => 'fee_settings',
            'record_id' => 1,
            'old_values' => ['packing_fee' => 550],
            'new_values' => ['packing_fee' => 600],
            'reason' => 'Penyesuaian biaya packing',
            'created_at' => now(),
        ]);

        // CS & Gudang forbidden from /laporan/keuangan
        $this->actingAs($this->cs1)->get('/laporan/keuangan')->assertForbidden();
        $this->actingAs($this->gudang)->get('/laporan/keuangan')->assertForbidden();
        $this->actingAs($this->gudang)->get('/laporan/toko')->assertForbidden();

        // Admin sees separated profits, platform breakdown, and audit logs
        $this->actingAs($this->admin)
            ->get('/laporan/keuangan')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Reports/FinancialAudit')
                ->where('summary.net_gmv', 300000)
                ->where('summary.profit_completed', 25650)
                ->where('summary.profit_in_transit', 53150)
                ->where('summary.net_profit', 78800)
                ->has('byPlatform', 2)
                ->has('auditPreview')
            );

        // Export Excel logs to audit_logs
        $this->actingAs($this->admin)
            ->get('/laporan/keuangan/ekspor?format=xlsx')
            ->assertStatus(202);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->admin->id,
            'action' => 'ekspor_laporan_keuangan',
        ]);
    }
}
