<?php

namespace Tests\Feature\DualMode;

use App\Models\MarketplaceWebhookLog;
use App\Models\Store;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase1MigrationTest extends TestCase
{
    public function test_phase_1_dual_mode_migrations_can_fresh_rollback_and_remigrate_cleanly(): void
    {
        Artisan::call('migrate:fresh');

        $this->assertTrue(Schema::hasColumns('stores', [
            'sync_mode',
            'external_shop_id',
            'credentials_encrypted',
            'access_token_expires_at',
            'refresh_token_expires_at',
            'auth_expire_at',
            'last_synced_at',
            'sync_status',
        ]));

        $this->assertTrue(Schema::hasColumns('orders', [
            'data_source',
            'marketplace_status',
            'shipping_label_path',
            'ship_by_date',
            'rts_flag',
            'rts_detected_at',
            'rts_followup_status',
            'escrow_gross',
            'escrow_fees',
            'escrow_payout_actual',
            'escrow_diff_amount',
            'escrow_reconciled_at',
        ]));

        $this->assertTrue(Schema::hasTable('marketplace_webhook_logs'));
        $this->assertTrue(Schema::hasColumns('marketplace_webhook_logs', [
            'provider',
            'store_id',
            'event_code',
            'idempotency_key',
            'payload_hash',
            'status',
            'error_message',
            'processed_at',
        ]));

        // Rollback migrasi Fase 1 Dual-Mode (+ allow_api_arrange_shipment + allow_api_bulk_arrange_shipment + label_print_tracking)
        Artisan::call('migrate:rollback', ['--step' => 7]);

        $this->assertFalse(Schema::hasTable('marketplace_webhook_logs'));
        $this->assertFalse(Schema::hasColumn('stores', 'sync_mode'));
        $this->assertFalse(Schema::hasColumn('stores', 'credentials_encrypted'));
        $this->assertFalse(Schema::hasColumn('orders', 'data_source'));
        $this->assertFalse(Schema::hasColumn('orders', 'escrow_payout_actual'));

        // Re-migrate kembali untuk memastikan migrasi ulang bersih
        Artisan::call('migrate');

        $this->assertTrue(Schema::hasTable('marketplace_webhook_logs'));
        $this->assertTrue(Schema::hasColumns('stores', ['sync_mode', 'credentials_encrypted']));
        $this->assertTrue(Schema::hasColumns('orders', ['data_source', 'escrow_payout_actual']));
    }

    public function test_unique_constraints_on_stores_and_webhook_logs(): void
    {
        Artisan::call('migrate:fresh');

        // Multiple stores with null external_shop_id must be allowed (manual_only stores)
        $manualA = Store::create(['name' => 'Manual A', 'platform' => 'shopee', 'is_active' => true]);
        $manualB = Store::create(['name' => 'Manual B', 'platform' => 'shopee', 'is_active' => true]);
        $this->assertNotSame($manualA->id, $manualB->id);

        // Duplicate non-null (platform, external_shop_id) must fail
        Store::create([
            'name' => 'API Shop 1',
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'external_shop_id' => '99887766',
            'is_active' => true,
        ]);

        $this->expectException(QueryException::class);

        Store::create([
            'name' => 'API Shop 1 Duplicate',
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'external_shop_id' => '99887766',
            'is_active' => true,
        ]);
    }

    public function test_webhook_log_enforces_unique_idempotency_key(): void
    {
        Artisan::call('migrate:fresh');

        $store = Store::create(['name' => 'Shopee API', 'platform' => 'shopee', 'is_active' => true]);

        MarketplaceWebhookLog::create([
            'provider' => 'shopee',
            'store_id' => $store->id,
            'event_code' => '3',
            'idempotency_key' => 'shopee:3:SHP001:READY_TO_SHIP',
            'payload_hash' => hash('sha256', '{"order_sn":"SHP001"}'),
            'status' => 'processed',
        ]);

        $this->expectException(QueryException::class);

        MarketplaceWebhookLog::create([
            'provider' => 'shopee',
            'store_id' => $store->id,
            'event_code' => '3',
            'idempotency_key' => 'shopee:3:SHP001:READY_TO_SHIP',
            'payload_hash' => hash('sha256', '{"order_sn":"SHP001"}'),
            'status' => 'pending',
        ]);
    }
}
