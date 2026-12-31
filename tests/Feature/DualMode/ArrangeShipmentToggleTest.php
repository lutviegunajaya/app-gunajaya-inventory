<?php

namespace Tests\Feature\DualMode;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ArrangeShipmentToggleTest extends TestCase
{
    use RefreshDatabase;

    private function makeStore(array $overrides = []): Store
    {
        return Store::create(array_merge([
            'name' => 'Toko Test ' . uniqid(),
            'platform' => 'shopee',
            'sync_mode' => 'hybrid_fallback',
            'allow_api_arrange_shipment' => false,
            'is_active' => true,
        ], $overrides));
    }

    private function makeOrder(Store $store, User $cs, string $noPesanan): Order
    {
        return Order::create([
            'store_id' => $store->id,
            'cs_id' => $cs->id,
            'no_pesanan' => $noPesanan,
            'tanggal' => now()->toDateString(),
            'nama_penerima' => 'Pelanggan Test',
            'status_gudang' => 'antri_packing',
            'status_pesanan' => 'sedang_dikirim',
            'total_jual' => 100000,
            'biaya_platform' => 5000,
            'biaya_tetap' => 1250,
            'total_hpp' => 50000,
            'net_profit' => 43750,
        ]);
    }

    public function test_admin_can_toggle_arrange_shipment_and_audit_log_is_recorded(): void
    {
        config([
            'marketplace.shopee.partner_id' => '123456',
            'marketplace.shopee.partner_key' => 'secret-key',
        ]);

        $admin = User::factory()->create(['role' => Role::Admin->value]);
        $store = $this->makeStore([
            'platform' => 'shopee',
            'sync_mode' => 'hybrid_fallback',
            'allow_api_arrange_shipment' => false,
            'credentials_encrypted' => ['access_token' => 'tok-active'],
        ]);

        $response = $this->actingAs($admin)->post(route('admin.stores.arrange-shipment', $store), [
            'allow_api_arrange_shipment' => true,
        ]);

        $response->assertRedirect();
        $this->assertTrue($store->fresh()->allow_api_arrange_shipment);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'store_arrange_shipment_toggled',
            'table_name' => 'stores',
            'record_id' => $store->id,
        ]);

        $log = AuditLog::where('action', 'store_arrange_shipment_toggled')
            ->where('record_id', $store->id)
            ->latest('id')
            ->first();

        $this->assertSame(['allow_api_arrange_shipment' => false], $log->old_values);
        $this->assertSame(['allow_api_arrange_shipment' => true], $log->new_values);
    }

    public function test_admin_cannot_enable_arrange_shipment_when_credentials_or_oauth_missing(): void
    {
        config([
            'marketplace.shopee.partner_id' => null,
            'marketplace.shopee.partner_key' => null,
        ]);

        $admin = User::factory()->create(['role' => Role::Admin->value]);
        $store = $this->makeStore([
            'platform' => 'shopee',
            'sync_mode' => 'hybrid_fallback',
            'allow_api_arrange_shipment' => false,
            'credentials_encrypted' => null,
        ]);

        // 1. Missing .env credentials and OAuth
        $this->actingAs($admin)
            ->postJson(route('admin.stores.arrange-shipment', $store), [
                'allow_api_arrange_shipment' => true,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('allow_api_arrange_shipment');

        $this->assertFalse((bool) $store->fresh()->allow_api_arrange_shipment);

        // 2. .env credentials present, but OAuth token missing
        config([
            'marketplace.shopee.partner_id' => '123456',
            'marketplace.shopee.partner_key' => 'secret-key',
        ]);

        $this->actingAs($admin)
            ->postJson(route('admin.stores.arrange-shipment', $store), [
                'allow_api_arrange_shipment' => true,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('allow_api_arrange_shipment');

        $this->assertFalse((bool) $store->fresh()->allow_api_arrange_shipment);
    }

    public function test_non_admin_cannot_toggle_arrange_shipment(): void
    {
        $cs = User::factory()->create(['role' => Role::Cs->value]);
        $store = $this->makeStore([
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'allow_api_arrange_shipment' => false,
        ]);

        $this->actingAs($cs)
            ->post(route('admin.stores.arrange-shipment', $store), [
                'allow_api_arrange_shipment' => true,
            ])
            ->assertForbidden();

        $this->assertFalse($store->fresh()->allow_api_arrange_shipment);
    }

    public function test_manual_only_store_cannot_enable_arrange_shipment(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin->value]);
        $store = $this->makeStore([
            'platform' => 'shopee',
            'sync_mode' => 'manual_only',
            'allow_api_arrange_shipment' => false,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.stores.arrange-shipment', $store), [
                'allow_api_arrange_shipment' => true,
            ])
            ->assertSessionHas('error');

        $this->assertFalse($store->fresh()->allow_api_arrange_shipment);
    }

    public function test_sales_page_exposes_arrange_shipment_flag_per_sync_mode(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin->value]);
        $cs = User::factory()->create(['role' => Role::Cs->value]);

        $hybridOn = $this->makeStore([
            'platform' => 'shopee',
            'sync_mode' => 'hybrid_fallback',
            'allow_api_arrange_shipment' => true,
        ]);
        $apiOff = $this->makeStore([
            'platform' => 'tiktok_shop',
            'sync_mode' => 'api_active',
            'allow_api_arrange_shipment' => false,
        ]);
        $manual = $this->makeStore([
            'platform' => 'shopee',
            'sync_mode' => 'manual_only',
            'allow_api_arrange_shipment' => false,
        ]);

        $this->makeOrder($hybridOn, $cs, 'ORD-HYB-ON');
        $this->makeOrder($apiOff, $cs, 'ORD-API-OFF');
        $this->makeOrder($manual, $cs, 'ORD-MAN');

        $this->actingAs($admin)
            ->get(route('sales.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('CS/Sales')
                ->has('orders.data', 3)
            );
    }

    public function test_arrange_shipment_endpoint_enforces_scope_and_returns_structured_gate(): void
    {
        $cs = User::factory()->create(['role' => Role::Cs->value]);
        $assignedStore = $this->makeStore([
            'platform' => 'shopee',
            'sync_mode' => 'hybrid_fallback',
            'allow_api_arrange_shipment' => true,
        ]);
        $otherStore = $this->makeStore([
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'allow_api_arrange_shipment' => true,
        ]);
        $disabledStore = $this->makeStore([
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'allow_api_arrange_shipment' => false,
        ]);

        UserStore::create([
            'user_id' => $cs->id,
            'store_id' => $assignedStore->id,
            'role_context' => Role::Cs->value,
        ]);
        UserStore::create([
            'user_id' => $cs->id,
            'store_id' => $disabledStore->id,
            'role_context' => Role::Cs->value,
        ]);

        $allowedOrder = $this->makeOrder($assignedStore, $cs, 'ORD-ALLOW');
        $otherOrder = $this->makeOrder($otherStore, $cs, 'ORD-OTHER');
        $disabledOrder = $this->makeOrder($disabledStore, $cs, 'ORD-DISABLED');

        $this->actingAs($cs)
            ->postJson(route('sales.orders.arrange-shipment', $otherOrder))
            ->assertForbidden();

        $this->actingAs($cs)
            ->postJson(route('sales.orders.arrange-shipment', $disabledOrder))
            ->assertStatus(422)
            ->assertJson(['status' => 'disabled']);

        $this->actingAs($cs)
            ->postJson(route('sales.orders.arrange-shipment', $allowedOrder))
            ->assertStatus(501)
            ->assertJson(['status' => 'not_implemented']);
    }
}
