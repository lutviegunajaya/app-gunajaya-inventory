<?php

namespace Database\Seeders;

use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Database\Seeder;

class AppSettingSeeder extends Seeder
{
    public static function defaultValues(): array
    {
        return [
            'wholesale_hpp_limit' => 2000,
            'wholesale_tiers' => [
                [
                    'tier' => 1,
                    'label' => 'Tier 1',
                    'min_qty' => 1,
                    'max_qty' => 1,
                    'display_qty' => '1',
                    'divisor' => 1,
                    'rounding' => 'nearest',
                    'is_default' => false,
                ],
                [
                    'tier' => 2,
                    'label' => 'Tier 2 (saran)',
                    'min_qty' => 3,
                    'max_qty' => 4,
                    'display_qty' => '1 sampai 4, min 3',
                    'divisor' => 2,
                    'rounding' => 'nearest',
                    'is_default' => true,
                ],
                [
                    'tier' => 3,
                    'label' => 'Tier 3',
                    'min_qty' => 5,
                    'max_qty' => 9,
                    'display_qty' => '5 sampai 9',
                    'divisor' => 5,
                    'rounding' => 'ceil',
                    'is_default' => false,
                ],
                [
                    'tier' => 4,
                    'label' => 'Tier 4',
                    'min_qty' => 10,
                    'max_qty' => null,
                    'display_qty' => '10 atau lebih',
                    'divisor' => 10,
                    'rounding' => 'ceil',
                    'is_default' => false,
                ],
            ],
            'monitor_days_limit' => 7,
            'ready_before_minutes' => 60,
            'return_lost_days' => 14,
            'return_provisional_days' => 20,
            'daily_return_alert_pct' => 10,
            'cpc_spike_alert_pct' => 50,
            'low_stock_days' => 5,
            'warehouse_can_see_profit' => false,
        ];
    }

    public function run(): void
    {
        $admin = User::where('username', 'admin')->first();

        foreach (self::defaultValues() as $key => $value) {
            AppSetting::updateOrCreate(
                ['key' => $key],
                [
                    'value' => $value,
                    'updated_by' => $admin?->id,
                ]
            );
        }
    }
}
