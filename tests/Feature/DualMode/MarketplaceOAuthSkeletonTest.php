<?php

namespace Tests\Feature\DualMode;

use App\Jobs\Marketplace\RefreshMarketplaceTokensJob;
use App\Models\AuditLog;
use App\Models\Store;
use App\Models\User;
use App\Services\Marketplace\ShopeeConnector;
use App\Services\Marketplace\TikTokShopConnector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MarketplaceOAuthSkeletonTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_admin_cannot_access_oauth_authorize_or_callback(): void
    {
        $csUser = User::factory()->create(['role' => 'cs', 'is_active' => true]);
        $store = Store::create([
            'name' => 'Toko Shopee Test',
            'platform' => 'shopee',
            'sync_mode' => 'manual_only',
            'is_active' => true,
        ]);

        $this->actingAs($csUser)
            ->get(route('admin.stores.oauth.authorize', $store))
            ->assertForbidden();

        $this->actingAs($csUser)
            ->get(route('admin.oauth.callback', ['platform' => 'shopee', 'state' => 'abc', 'code' => '123']))
            ->assertForbidden();
    }

    public function test_admin_authorize_stores_state_and_handles_missing_credentials_gracefully(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $store = Store::create([
            'name' => 'Toko TikTok Test',
            'platform' => 'tiktok',
            'sync_mode' => 'manual_only',
            'is_active' => true,
        ]);

        config()->set('marketplace.tiktok.app_key', null);

        $response = $this->actingAs($admin)
            ->get(route('admin.stores.oauth.authorize', $store));

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('error');
        $response->assertSessionHas('marketplace_oauth_state');

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'store_oauth_authorize_initiated',
            'table_name' => 'stores',
            'record_id' => $store->id,
        ]);
    }

    public function test_admin_callback_rejects_invalid_state_and_logs_audit(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $response = $this->actingAs($admin)
            ->get(route('admin.oauth.callback', [
                'platform' => 'shopee',
                'state' => 'invalid-state',
                'code' => 'auth-code-123',
            ]));

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('error');

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'store_oauth_callback_failed',
            'table_name' => 'stores',
        ]);
    }

    public function test_admin_callback_exchanges_shopee_token_and_persists_encrypted_credentials(): void
    {
        config()->set('marketplace.shopee.partner_id', '123456');
        config()->set('marketplace.shopee.partner_key', 'test-partner-key');

        Http::fake([
            '*/api/v2/auth/token/get*' => Http::response([
                'access_token' => 'shopee-access-xyz',
                'refresh_token' => 'shopee-refresh-xyz',
                'expire_in' => 14400,
            ], 200),
        ]);

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $store = Store::create([
            'name' => 'Toko Shopee OAuth',
            'platform' => 'shopee',
            'sync_mode' => 'hybrid_fallback',
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin)
            ->withSession([
                'marketplace_oauth_state' => [
                    'state' => 'valid-state-shopee',
                    'store_id' => $store->id,
                    'platform' => 'shopee',
                    'user_id' => $admin->id,
                    'expires_at' => now()->addMinutes(10)->timestamp,
                ],
            ])
            ->get(route('admin.oauth.callback', [
                'platform' => 'shopee',
                'state' => 'valid-state-shopee',
                'code' => 'auth-code-xyz',
                'shop_id' => '998877',
            ]));

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('success');

        $store->refresh();
        $this->assertSame('998877', $store->external_shop_id);
        $this->assertSame('connected', $store->sync_status);
        $this->assertSame('shopee-access-xyz', $store->credentials_encrypted['access_token']);
        $this->assertSame('shopee-refresh-xyz', $store->credentials_encrypted['refresh_token']);
        $this->assertNotNull($store->access_token_expires_at);
        $this->assertNotNull($store->refresh_token_expires_at);
        $this->assertNotNull($store->auth_expire_at);

        $audit = AuditLog::where('action', 'store_oauth_token_exchanged')
            ->where('record_id', $store->id)
            ->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString('shopee-access-xyz', json_encode($audit->new_values));
    }

    public function test_admin_callback_exchanges_tiktok_token_and_persists_encrypted_credentials(): void
    {
        config()->set('marketplace.tiktok.app_key', 'tiktok-app-key');
        config()->set('marketplace.tiktok.app_secret', 'tiktok-app-secret');

        Http::fake([
            '*/api/v2/token/get*' => Http::response([
                'code' => 0,
                'data' => [
                    'access_token' => 'tiktok-access-abc',
                    'refresh_token' => 'tiktok-refresh-abc',
                    'access_token_expire_in' => 86400,
                    'refresh_token_expire_in' => 864000,
                ],
            ], 200),
        ]);

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $store = Store::create([
            'name' => 'Toko TikTok OAuth',
            'platform' => 'tiktok',
            'sync_mode' => 'api_active',
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin)
            ->withSession([
                'marketplace_oauth_state' => [
                    'state' => 'valid-state-tiktok',
                    'store_id' => $store->id,
                    'platform' => 'tiktok',
                    'user_id' => $admin->id,
                    'expires_at' => now()->addMinutes(10)->timestamp,
                ],
            ])
            ->get(route('admin.oauth.callback', [
                'platform' => 'tiktok',
                'state' => 'valid-state-tiktok',
                'code' => 'tiktok-auth-code',
            ]));

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('success');

        $store->refresh();
        $this->assertSame('connected', $store->sync_status);
        $this->assertSame('tiktok-access-abc', $store->credentials_encrypted['access_token']);
        $this->assertSame('tiktok-refresh-abc', $store->credentials_encrypted['refresh_token']);
    }

    public function test_admin_callback_logs_failure_when_marketplace_returns_error(): void
    {
        config()->set('marketplace.shopee.partner_id', '123456');
        config()->set('marketplace.shopee.partner_key', 'test-partner-key');

        Http::fake([
            '*/api/v2/auth/token/get*' => Http::response([
                'error' => 'invalid_code',
                'message' => 'Code expired',
            ], 400),
        ]);

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $store = Store::create([
            'name' => 'Toko Shopee Error',
            'platform' => 'shopee',
            'external_shop_id' => '554433',
            'sync_mode' => 'manual_only',
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin)
            ->withSession([
                'marketplace_oauth_state' => [
                    'state' => 'valid-state-err',
                    'store_id' => $store->id,
                    'platform' => 'shopee',
                    'user_id' => $admin->id,
                    'expires_at' => now()->addMinutes(10)->timestamp,
                ],
            ])
            ->get(route('admin.oauth.callback', [
                'platform' => 'shopee',
                'state' => 'valid-state-err',
                'code' => 'expired-code',
            ]));

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('error');

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'store_oauth_callback_failed',
            'table_name' => 'stores',
            'record_id' => $store->id,
        ]);
    }

    public function test_refresh_job_covers_hybrid_fallback_and_audits_failures(): void
    {
        config()->set('marketplace.shopee.partner_id', '123456');
        config()->set('marketplace.shopee.partner_key', 'test-partner-key');

        Http::fake([
            '*/api/v2/auth/access_token/get*' => Http::response([
                'error' => 'invalid_refresh_token',
                'message' => 'Refresh token revoked',
            ], 400),
        ]);

        $store = Store::create([
            'name' => 'Toko Pilot Hybrid',
            'platform' => 'shopee',
            'external_shop_id' => '112233',
            'sync_mode' => 'hybrid_fallback',
            'is_active' => true,
            'credentials_encrypted' => [
                'access_token' => 'old-access',
                'refresh_token' => 'revoked-refresh',
            ],
            'access_token_expires_at' => now()->addMinutes(10),
        ]);

        (new RefreshMarketplaceTokensJob())->handle(
            app(ShopeeConnector::class),
            app(TikTokShopConnector::class)
        );

        $store->refresh();
        $this->assertSame('token_error', $store->sync_status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'store_token_refresh_failed',
            'table_name' => 'stores',
            'record_id' => $store->id,
        ]);
    }

    public function test_admin_authorize_redirects_to_shopee_and_tiktok_when_credentials_configured(): void
    {
        config()->set('marketplace.shopee.partner_id', '123456');
        config()->set('marketplace.shopee.partner_key', 'test-partner-key');
        config()->set('marketplace.shopee.base_url', 'https://partner.shopeemobile.com');
        config()->set('marketplace.tiktok.app_key', 'tiktok-app-key');
        config()->set('marketplace.tiktok.auth_url', 'https://auth.tiktok-shops.com');

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $shopeeStore = Store::create([
            'name' => 'Toko Shopee Live Auth',
            'platform' => 'shopee',
            'sync_mode' => 'hybrid_fallback',
            'is_active' => true,
        ]);

        $shopeeResponse = $this->actingAs($admin)
            ->get(route('admin.stores.oauth.authorize', $shopeeStore));

        $shopeeResponse->assertRedirect();
        $shopeeTarget = $shopeeResponse->headers->get('Location');
        $this->assertStringStartsWith('https://partner.shopeemobile.com/api/v2/shop/auth_partner?', $shopeeTarget);
        $this->assertStringContainsString('partner_id=123456', $shopeeTarget);
        $this->assertStringContainsString('sign=', $shopeeTarget);
        $this->assertStringContainsString('state=', $shopeeTarget);

        $tiktokStore = Store::create([
            'name' => 'Toko TikTok Live Auth',
            'platform' => 'tiktok',
            'sync_mode' => 'hybrid_fallback',
            'is_active' => true,
        ]);

        $tiktokResponse = $this->actingAs($admin)
            ->get(route('admin.stores.oauth.authorize', $tiktokStore));

        $tiktokResponse->assertRedirect();
        $tiktokTarget = $tiktokResponse->headers->get('Location');
        $this->assertStringStartsWith('https://auth.tiktok-shops.com/oauth/authorize?', $tiktokTarget);
        $this->assertStringContainsString('app_key=tiktok-app-key', $tiktokTarget);
        $this->assertStringContainsString('state=', $tiktokTarget);

        $tiktokShopStore = Store::create([
            'name' => 'Toko TikTok Shop Alias',
            'platform' => 'tiktok_shop',
            'sync_mode' => 'hybrid_fallback',
            'is_active' => true,
        ]);

        $tiktokShopResponse = $this->actingAs($admin)
            ->get(route('admin.stores.oauth.authorize', $tiktokShopStore));

        $tiktokShopResponse->assertRedirect();
        $this->assertSame('tiktok', session('marketplace_oauth_state.platform'));
    }

    public function test_admin_callback_handles_marketplace_error_query_parameter_and_logs_audit(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $store = Store::create([
            'name' => 'Toko Shopee Denied',
            'platform' => 'shopee',
            'sync_mode' => 'hybrid_fallback',
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin)
            ->withSession([
                'marketplace_oauth_state' => [
                    'state' => 'valid-state-denied',
                    'store_id' => $store->id,
                    'platform' => 'shopee',
                    'user_id' => $admin->id,
                    'expires_at' => now()->addMinutes(10)->timestamp,
                ],
            ])
            ->get(route('admin.oauth.callback', [
                'platform' => 'shopee',
                'state' => 'valid-state-denied',
                'error' => 'access_denied',
                'error_description' => 'Seller cancelled authorization',
            ]));

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('error');

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'store_oauth_callback_failed',
            'table_name' => 'stores',
            'record_id' => $store->id,
        ]);
    }
}
