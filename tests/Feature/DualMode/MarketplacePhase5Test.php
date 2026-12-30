<?php

namespace Tests\Feature\DualMode;

use App\Enums\Role;
use App\Jobs\Marketplace\PollMarketplaceFallbackOrdersJob;
use App\Models\MarketplaceWebhookLog;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MarketplacePhase5Test extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_toggle_sync_mode_reauthorize_and_trigger_rate_limited_manual_sync(): void
    {
        Queue::fake();

        $admin = User::factory()->create(['role' => Role::Admin->value, 'is_active' => true]);
        $store = Store::create([
            'name' => 'Toko Phase 5',
            'platform' => 'shopee',
            'is_active' => true,
            'sync_mode' => 'manual_only',
        ]);

        // 1. Manual sync blocked when manual_only
        $this->actingAs($admin)
            ->post("/pengaturan/toko/{$store->id}/manual-sync")
            ->assertRedirect()
            ->assertSessionHas('error');

        // 2. Toggle sync_mode to api_active
        $this->actingAs($admin)
            ->post("/pengaturan/toko/{$store->id}/sync-mode", ['sync_mode' => 'api_active'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('api_active', $store->fresh()->sync_mode);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'store_sync_mode_updated',
            'table_name' => 'stores',
            'record_id' => $store->id,
        ]);

        // 3. Re-authorize extends auth_expire_at by ~365 days
        $this->actingAs($admin)
            ->post("/pengaturan/toko/{$store->id}/reauthorize")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNotNull($store->fresh()->auth_expire_at);
        $this->assertTrue($store->fresh()->auth_expire_at->greaterThan(now()->addDays(360)));

        // 4. Manual sync dispatches job and rate limits second immediate attempt
        $this->actingAs($admin)
            ->post("/pengaturan/toko/{$store->id}/manual-sync")
            ->assertRedirect()
            ->assertSessionHas('success');

        Queue::assertPushed(PollMarketplaceFallbackOrdersJob::class, 1);

        $this->actingAs($admin)
            ->post("/pengaturan/toko/{$store->id}/manual-sync")
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_admin_users_stores_page_exposes_observability_failed_logs_and_order_summary(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin->value, 'is_active' => true]);
        $store = Store::create([
            'name' => 'Toko Obs',
            'platform' => 'shopee',
            'is_active' => true,
            'sync_mode' => 'hybrid_fallback',
            'auth_expire_at' => now()->addDays(7),
        ]);

        $log = MarketplaceWebhookLog::create([
            'provider' => 'shopee',
            'store_id' => $store->id,
            'event_code' => 'order_status_update',
            'idempotency_key' => 'obs-key-1',
            'payload_hash' => hash('sha256', 'obs'),
            'status' => 'failed',
            'error_message' => 'Token expired',
        ]);

        Order::create([
            'store_id' => $store->id,
            'cs_id' => $admin->id,
            'no_pesanan' => 'UNPAID-OBS-1',
            'nama_penerima' => 'Penerima Obs',
            'tanggal' => now()->toDateString(),
            'status_gudang' => 'unpaid_archive',
            'total_harga_jual' => 0,
            'total_hpp' => 0,
        ]);

        $response = $this->actingAs($admin)->get('/pengaturan/pengguna');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/UsersStores/Index')
            ->where('observability.order_summary.unpaid_count', 1)
            ->where('observability.failed_logs.0.error_code', "WH-SHOPEE-{$log->id}")
        );
    }
}
