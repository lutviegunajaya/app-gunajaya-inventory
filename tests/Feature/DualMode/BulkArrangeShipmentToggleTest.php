<?php

namespace Tests\Feature\DualMode;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BulkArrangeShipmentToggleTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(Role $role, string $email): User
    {
        return User::create([
            'name' => ucfirst($role->value),
            'username' => strstr($email, '@', true),
            'email' => $email,
            'password' => Hash::make('password123'),
            'role' => $role->value,
            'is_active' => true,
        ]);
    }

    public function test_bulk_toggle_requires_allow_api_arrange_shipment_and_auto_disables_when_parent_disabled(): void
    {
        config([
            'marketplace.shopee.partner_id' => '123456',
            'marketplace.shopee.partner_key' => 'secret-key',
        ]);

        $admin = $this->createUser(Role::Admin, 'admin-bulk@example.test');
        $store = Store::create([
            'name' => 'Shopee Bulk Guard',
            'platform' => 'shopee',
            'sync_mode' => 'hybrid_fallback',
            'allow_api_arrange_shipment' => false,
            'allow_api_bulk_arrange_shipment' => false,
            'credentials_encrypted' => ['access_token' => 'tok-active'],
            'is_active' => true,
        ]);

        // Cannot enable bulk when parent toggle is OFF
        $this->actingAs($admin)
            ->post(route('admin.stores.bulk-arrange-shipment', $store), [
                'allow_api_bulk_arrange_shipment' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertFalse((bool) $store->fresh()->allow_api_bulk_arrange_shipment);

        // Enable parent, then enable bulk
        $this->actingAs($admin)
            ->post(route('admin.stores.arrange-shipment', $store), [
                'allow_api_arrange_shipment' => true,
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('admin.stores.bulk-arrange-shipment', $store), [
                'allow_api_bulk_arrange_shipment' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue((bool) $store->fresh()->allow_api_bulk_arrange_shipment);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'store_bulk_arrange_shipment_toggled',
            'table_name' => 'stores',
            'record_id' => $store->id,
        ]);

        // Disabling parent must auto-disable bulk
        $this->actingAs($admin)
            ->post(route('admin.stores.arrange-shipment', $store), [
                'allow_api_arrange_shipment' => false,
            ])
            ->assertRedirect();

        $this->assertFalse((bool) $store->fresh()->allow_api_arrange_shipment);
        $this->assertFalse((bool) $store->fresh()->allow_api_bulk_arrange_shipment);
    }

    public function test_bulk_arrange_shipment_rejects_mixed_stores(): void
    {
        $admin = $this->createUser(Role::Admin, 'admin-mixed@example.test');
        $storeA = Store::create([
            'name' => 'Store A',
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'allow_api_arrange_shipment' => true,
            'allow_api_bulk_arrange_shipment' => true,
            'is_active' => true,
        ]);
        $storeB = Store::create([
            'name' => 'Store B',
            'platform' => 'tiktok',
            'sync_mode' => 'api_active',
            'allow_api_arrange_shipment' => true,
            'allow_api_bulk_arrange_shipment' => true,
            'is_active' => true,
        ]);

        $orderA = Order::create([
            'no_pesanan' => 'SHP-MIX-1',
            'nama_penerima' => 'Budi',
            'store_id' => $storeA->id,
            'cs_id' => $admin->id,
            'tanggal' => now()->toDateString(),
            'status_pesanan' => 'perlu_diproses',
            'status_gudang' => 'perlu_diproses',
            'total_harga_jual' => 100000,
        ]);
        $orderB = Order::create([
            'no_pesanan' => 'TIK-MIX-2',
            'nama_penerima' => 'Budi',
            'store_id' => $storeB->id,
            'cs_id' => $admin->id,
            'tanggal' => now()->toDateString(),
            'status_pesanan' => 'perlu_diproses',
            'status_gudang' => 'perlu_diproses',
            'total_harga_jual' => 120000,
        ]);

        $this->actingAs($admin)
            ->postJson(route('sales.orders.bulk-arrange-shipment'), [
                'order_ids' => [$orderA->id, $orderB->id],
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'mixed_stores');
    }

    public function test_bulk_arrange_shipment_rejects_when_toggle_off(): void
    {
        $admin = $this->createUser(Role::Admin, 'admin-off@example.test');
        $store = Store::create([
            'name' => 'Store Off',
            'platform' => 'shopee',
            'sync_mode' => 'hybrid_fallback',
            'allow_api_arrange_shipment' => true,
            'allow_api_bulk_arrange_shipment' => false,
            'is_active' => true,
        ]);

        $order = Order::create([
            'no_pesanan' => 'SHP-OFF-1',
            'nama_penerima' => 'Budi',
            'store_id' => $store->id,
            'cs_id' => $admin->id,
            'tanggal' => now()->toDateString(),
            'status_pesanan' => 'perlu_diproses',
            'status_gudang' => 'perlu_diproses',
            'total_harga_jual' => 100000,
        ]);

        $this->actingAs($admin)
            ->postJson(route('sales.orders.bulk-arrange-shipment'), [
                'order_ids' => [$order->id],
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'disabled');
    }

    public function test_bulk_arrange_shipment_returns_501_without_mutating_orders_and_logs_audit(): void
    {
        $admin = $this->createUser(Role::Admin, 'admin-501@example.test');
        $store = Store::create([
            'name' => 'Store 501',
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'allow_api_arrange_shipment' => true,
            'allow_api_bulk_arrange_shipment' => true,
            'is_active' => true,
        ]);

        $order1 = Order::create([
            'no_pesanan' => 'SHP-501-1',
            'nama_penerima' => 'Budi',
            'store_id' => $store->id,
            'cs_id' => $admin->id,
            'tanggal' => now()->toDateString(),
            'status_pesanan' => 'perlu_diproses',
            'status_gudang' => 'perlu_diproses',
            'total_harga_jual' => 100000,
        ]);
        $order2 = Order::create([
            'no_pesanan' => 'SHP-501-2',
            'nama_penerima' => 'Budi',
            'store_id' => $store->id,
            'cs_id' => $admin->id,
            'tanggal' => now()->toDateString(),
            'status_pesanan' => 'perlu_diproses',
            'status_gudang' => 'perlu_diproses',
            'total_harga_jual' => 150000,
        ]);

        $this->actingAs($admin)
            ->postJson(route('sales.orders.bulk-arrange-shipment'), [
                'order_ids' => [$order1->id, $order2->id],
            ])
            ->assertStatus(501)
            ->assertJsonPath('status', 'not_implemented');

        $this->assertSame('perlu_diproses', $order1->fresh()->status_pesanan);
        $this->assertSame('perlu_diproses', $order2->fresh()->status_pesanan);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'bulk_arrange_shipment_not_implemented',
            'table_name' => 'orders',
            'record_id' => $store->id,
        ]);
    }
}
