<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\FeeSetting;
use App\Models\Store;
use App\Models\User;
use App\Services\PricingService;
use Database\Seeders\AppSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SettingsAndPricingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AppSettingSeeder::class);
        $this->admin = User::factory()->create([
            'role' => Role::Admin->value,
            'must_change_password' => false,
        ]);
    }

    public function test_pricing_service_computes_exact_suggested_price_for_non_wholesale_hpp(): void
    {
        $pricing = app(PricingService::class);
        $result = $pricing->calculateSuggestedPrices(50000);

        $this->assertFalse($result['is_wholesale']);
        $this->assertSame(0.445, $result['divisor']);
        $this->assertSame(1850.0, $result['fixed_total']);
        $this->assertSame(116500, $result['suggested_price']);
    }

    #[DataProvider('wholesaleTierProvider')]
    public function test_pricing_service_matches_all_12_wholesale_tier_prices_from_prd(int $hpp, array $expectedPrices): void
    {
        $pricing = app(PricingService::class);
        $result = $pricing->calculateSuggestedPrices($hpp);

        $this->assertTrue($result['is_wholesale']);
        $this->assertSame($expectedPrices[1], $result['suggested_price']);
        $this->assertSame(
            $expectedPrices,
            collect($result['tiers'])->pluck('price_per_pcs')->all(),
        );
    }

    public static function wholesaleTierProvider(): array
    {
        return [
            'HPP 500' => [500, [5300, 3200, 2000, 1600]],
            'HPP 1000' => [1000, [6400, 4300, 3100, 2700]],
            'HPP 1800' => [1800, [8200, 6100, 4900, 4500]],
        ];
    }

    public function test_pricing_service_calculates_margin_warning_thresholds_dynamically(): void
    {
        $pricing = app(PricingService::class);
        $fee = $pricing->getActiveFeeSetting();
        $thresholds = $pricing->getMarginThresholds($fee);

        $this->assertSame(33.0, $thresholds['before_ad_sync']);
        $this->assertSame(22.0, $thresholds['after_ad_sync']);
    }

    public function test_admin_can_update_per_store_fee_setting_and_copy_to_another_store(): void
    {
        $storeA = Store::create(['name' => 'Toko A', 'platform' => 'shopee', 'is_active' => true]);
        $storeB = Store::create(['name' => 'Toko B', 'platform' => 'tiktok_shop', 'is_active' => true]);

        $response = $this->actingAs($this->admin)->post('/pengaturan/biaya', [
            'store_id' => $storeA->id,
            'marketplace_fixed_fee' => 1500,
            'refund_fixed_fee_on_return' => true,
            'packing_fee' => 700,
            'platform_fee_pct' => 20,
            'ad_benchmark_pct' => 10,
            'return_benchmark_pct' => 8,
            'target_margin_pct' => 15,
            'wholesale_hpp_limit' => 2500,
        ]);

        $response->assertRedirect();
        $this->assertSame('1500.00', FeeSetting::where('store_id', $storeA->id)->first()->marketplace_fixed_fee);
        $this->assertTrue(AuditLog::where('action', 'fee_setting.updated')->exists());

        $copyResponse = $this->actingAs($this->admin)->post('/pengaturan/biaya/salin', [
            'source_store_id' => $storeA->id,
            'target_store_ids' => [$storeB->id],
        ]);

        $copyResponse->assertRedirect();
        $this->assertSame('1500.00', FeeSetting::where('store_id', $storeB->id)->first()->marketplace_fixed_fee);
        $this->assertTrue(AuditLog::where('action', 'fee_setting.copied')->exists());
    }

    public function test_fee_setting_validation_rejects_total_percentage_100_or_more(): void
    {
        $store = Store::create(['name' => 'Toko C', 'platform' => 'shopee', 'is_active' => true]);

        $response = $this->actingAs($this->admin)->post('/pengaturan/biaya', [
            'store_id' => $store->id,
            'marketplace_fixed_fee' => 1250,
            'refund_fixed_fee_on_return' => true,
            'packing_fee' => 600,
            'platform_fee_pct' => 50,
            'ad_benchmark_pct' => 20,
            'return_benchmark_pct' => 15,
            'target_margin_pct' => 15,
        ]);

        $response->assertSessionHasErrors('target_margin_pct');
    }

    public function test_non_admin_cannot_access_admin_settings_routes(): void
    {
        $cs = User::factory()->create([
            'role' => Role::Cs->value,
            'must_change_password' => false,
        ]);

        $this->actingAs($cs)->get('/pengaturan/biaya')->assertForbidden();
        $this->actingAs($cs)->get('/pengaturan/pengguna')->assertForbidden();
        $this->actingAs($cs)->get('/pengaturan/kurir')->assertForbidden();
        $this->actingAs($cs)->get('/pengaturan/printer')->assertForbidden();
    }
}
