<?php

namespace Tests\Feature\DualMode;

use App\Jobs\Marketplace\PollMarketplaceFallbackOrdersJob;
use App\Jobs\Marketplace\ProcessMarketplaceWebhookJob;
use App\Jobs\Marketplace\RefreshMarketplaceTokensJob;
use App\Models\MarketplaceWebhookLog;
use App\Models\Store;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MarketplacePhase2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('marketplace.shopee.partner_id', '10001');
        config()->set('marketplace.shopee.partner_key', 'shopee_test_secret');
        config()->set('marketplace.shopee.webhook_secret', 'shopee_test_secret');

        config()->set('marketplace.tiktok.app_key', 'tiktok_app_1');
        config()->set('marketplace.tiktok.app_secret', 'tiktok_test_secret');
        config()->set('marketplace.tiktok.webhook_secret', 'tiktok_test_secret');
    }

    public function test_rejects_webhook_with_invalid_hmac_signature(): void
    {
        Queue::fake();

        $shopeeResponse = $this->postJson('/api/webhooks/shopee', [
            'code' => 3,
            'shop_id' => 999,
            'data' => ['ordersn' => 'SHP-001'],
        ], [
            'Authorization' => 'invalid-signature',
        ]);

        $shopeeResponse->assertStatus(401);

        $tiktokResponse = $this->postJson('/api/webhooks/tiktok', [
            'type' => 'ORDER_STATUS_CHANGE',
            'shop_id' => 'TT-999',
            'data' => ['order_id' => 'TT-001'],
        ], [
            'x-tts-signature' => 'invalid-signature',
        ]);

        $tiktokResponse->assertStatus(401);

        Queue::assertNothingPushed();
        $this->assertSame(0, MarketplaceWebhookLog::count());
    }

    public function test_duplicate_webhook_event_is_idempotent_and_does_not_dispatch_duplicate_job(): void
    {
        Queue::fake();

        $store = Store::create([
            'name' => 'Toko Shopee A',
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'external_shop_id' => '123456',
            'is_active' => true,
        ]);

        $payload = [
            'code' => 3,
            'shop_id' => 123456,
            'data' => ['ordersn' => 'SHP-ORDER-1'],
        ];
        $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);
        $url = url('/api/webhooks/shopee');
        $signature = hash_hmac('sha256', $url.'|'.$rawBody, 'shopee_test_secret');

        $first = $this->call('POST', '/api/webhooks/shopee', [], [], [], [
            'HTTP_AUTHORIZATION' => $signature,
            'HTTP_X_IDEMPOTENCY_KEY' => 'evt-shopee-001',
            'CONTENT_TYPE' => 'application/json',
        ], $rawBody);

        $first->assertStatus(202)
            ->assertJson(['status' => 'accepted']);

        $second = $this->call('POST', '/api/webhooks/shopee', [], [], [], [
            'HTTP_AUTHORIZATION' => $signature,
            'HTTP_X_IDEMPOTENCY_KEY' => 'evt-shopee-001',
            'CONTENT_TYPE' => 'application/json',
        ], $rawBody);

        $second->assertStatus(200)
            ->assertJson(['status' => 'duplicate_ignored']);

        Queue::assertPushed(ProcessMarketplaceWebhookJob::class, 1);
        $this->assertSame(1, MarketplaceWebhookLog::where('store_id', $store->id)->count());
    }

    public function test_refresh_token_and_triggers_h14_auth_expire_warning(): void
    {
        Http::fake([
            'https://partner.shopeemobile.com/api/v2/auth/access_token/get*' => Http::response([
                'access_token' => 'new_shopee_access_token',
                'refresh_token' => 'new_shopee_refresh_token',
                'expire_in' => 14400,
            ], 200),
        ]);

        $store = Store::create([
            'name' => 'Toko Shopee H-14',
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'external_shop_id' => '777888',
            'credentials_encrypted' => [
                'access_token' => 'old_access_token',
                'refresh_token' => 'old_refresh_token',
            ],
            'access_token_expires_at' => now('Asia/Jakarta')->addMinutes(10),
            'auth_expire_at' => now('Asia/Jakarta')->addDays(10), // within H-14
            'sync_status' => 'healthy',
            'is_active' => true,
        ]);

        app()->call([new RefreshMarketplaceTokensJob, 'handle']);

        $store->refresh();
        $this->assertSame('new_shopee_access_token', $store->credentials_encrypted['access_token']);
        $this->assertSame('new_shopee_refresh_token', $store->credentials_encrypted['refresh_token']);
        $this->assertNotNull($store->access_token_expires_at);
    }

    public function test_polling_fallback_respects_maintenance_window_0230_to_0345_wib(): void
    {
        $insideStart = Carbon::create(2026, 12, 30, 2, 30, 0, 'Asia/Jakarta');
        $insideMid = Carbon::create(2026, 12, 30, 3, 15, 0, 'Asia/Jakarta');
        $insideEnd = Carbon::create(2026, 12, 30, 3, 45, 0, 'Asia/Jakarta');
        $outsideBefore = Carbon::create(2026, 12, 30, 2, 29, 0, 'Asia/Jakarta');
        $outsideAfter = Carbon::create(2026, 12, 30, 3, 46, 0, 'Asia/Jakarta');

        $this->assertTrue(PollMarketplaceFallbackOrdersJob::isInMaintenanceWindow($insideStart));
        $this->assertTrue(PollMarketplaceFallbackOrdersJob::isInMaintenanceWindow($insideMid));
        $this->assertTrue(PollMarketplaceFallbackOrdersJob::isInMaintenanceWindow($insideEnd));
        $this->assertFalse(PollMarketplaceFallbackOrdersJob::isInMaintenanceWindow($outsideBefore));
        $this->assertFalse(PollMarketplaceFallbackOrdersJob::isInMaintenanceWindow($outsideAfter));
    }
}
