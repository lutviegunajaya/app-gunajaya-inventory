<?php

namespace Tests\Feature;

use App\Models\AdCost;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RbacAndStoreScopingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['web', 'auth', 'password.changed', 'role:admin'])
            ->get('/_test/admin-only', fn () => 'ok');

        Route::middleware(['web', 'auth', 'password.changed', 'role:cs,admin', 'store.access'])
            ->get('/_test/stores/{store}', fn (Store $store) => $store->name);
    }

    public function test_role_middleware_enforces_4_roles(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $cs = User::factory()->create(['role' => 'cs']);
        $gudang = User::factory()->create(['role' => 'gudang']);
        $iklan = User::factory()->create(['role' => 'operator_iklan']);

        $this->actingAs($admin)->get('/_test/admin-only')->assertOk();
        $this->actingAs($cs)->get('/_test/admin-only')->assertForbidden();
        $this->actingAs($gudang)->get('/_test/admin-only')->assertForbidden();
        $this->actingAs($iklan)->get('/_test/admin-only')->assertForbidden();
    }

    public function test_store_access_middleware_and_query_scope_filter_by_user_stores(): void
    {
        $storeA = Store::create(['name' => 'Toko A', 'platform' => 'shopee', 'is_active' => true]);
        $storeB = Store::create(['name' => 'Toko B', 'platform' => 'tiktok_shop', 'is_active' => true]);

        $cs = User::factory()->create(['role' => 'cs']);
        $admin = User::factory()->create(['role' => 'admin']);

        UserStore::create([
            'user_id' => $cs->id,
            'store_id' => $storeA->id,
            'role_context' => 'cs',
        ]);

        // Middleware check
        $this->actingAs($cs)->get("/_test/stores/{$storeA->id}")->assertOk();
        $this->actingAs($cs)->get("/_test/stores/{$storeB->id}")->assertForbidden();
        $this->actingAs($admin)->get("/_test/stores/{$storeB->id}")->assertOk();

        // Eloquent scopeAccessibleBy check
        $csStores = Store::accessibleBy($cs)->pluck('id')->all();
        $adminStores = Store::accessibleBy($admin)->pluck('id')->all();

        $this->assertEquals([$storeA->id], $csStores);
        $this->assertEqualsCanonicalizing([$storeA->id, $storeB->id], $adminStores);
    }

    public function test_policies_enforce_role_and_store_ownership(): void
    {
        $storeA = Store::create(['name' => 'Toko A', 'platform' => 'shopee', 'is_active' => true]);
        $storeB = Store::create(['name' => 'Toko B', 'platform' => 'tiktok_shop', 'is_active' => true]);

        $admin = User::factory()->create(['role' => 'admin']);
        $cs = User::factory()->create(['role' => 'cs']);
        $gudang = User::factory()->create(['role' => 'gudang']);
        $iklan = User::factory()->create(['role' => 'operator_iklan']);

        UserStore::create(['user_id' => $cs->id, 'store_id' => $storeA->id, 'role_context' => 'cs']);
        UserStore::create(['user_id' => $iklan->id, 'store_id' => $storeA->id, 'role_context' => 'operator_iklan']);

        $orderA = new Order(['store_id' => $storeA->id, 'status_gudang' => 'menunggu_packing', 'status_pesanan' => 'sedang_diproses']);
        $orderB = new Order(['store_id' => $storeB->id, 'status_gudang' => 'menunggu_packing', 'status_pesanan' => 'sedang_diproses']);
        $orderPacked = new Order(['store_id' => $storeA->id, 'status_gudang' => 'proses_packing', 'status_pesanan' => 'sedang_diproses']);

        // OrderPolicy
        $this->assertTrue($cs->can('view', $orderA));
        $this->assertFalse($cs->can('view', $orderB));
        $this->assertTrue($cs->can('cancel', $orderA));
        $this->assertFalse($cs->can('cancel', $orderPacked));
        $this->assertTrue($admin->can('correct', $orderPacked));
        $this->assertFalse($cs->can('correct', $orderPacked));
        $this->assertTrue($gudang->can('updateWarehouseStatus', $orderA));
        $this->assertFalse($iklan->can('viewAny', Order::class));

        // ProductPolicy (operator_iklan cannot view catalog/HPP)
        $product = new Product();
        $this->assertTrue($admin->can('updateHpp', $product));
        $this->assertFalse($cs->can('updateHpp', $product));
        $this->assertTrue($gudang->can('viewAny', Product::class));
        $this->assertTrue($gudang->can('adjustStock', $product));
        $this->assertFalse($iklan->can('viewAny', Product::class));

        // AdCostPolicy
        $adCostA = new AdCost(['store_id' => $storeA->id]);
        $adCostB = new AdCost(['store_id' => $storeB->id]);
        $this->assertTrue($iklan->can('view', $adCostA));
        $this->assertFalse($iklan->can('view', $adCostB));
        $this->assertTrue($iklan->can('update', $adCostA));
        $this->assertFalse($cs->can('update', $adCostA));
        $this->assertFalse($gudang->can('viewAny', AdCost::class));
    }
}
