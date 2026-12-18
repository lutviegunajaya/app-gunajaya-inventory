<?php

namespace Database\Seeders;

use App\Models\FeeSetting;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Seeder;

class FeeSettingSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('username', 'admin')->first();
        $effectiveFrom = now()->toDateString();

        $defaults = [
            'marketplace_fixed_fee' => '1250.00',
            'refund_fixed_fee_on_return' => true,
            'packing_fee' => '600.00',
            'platform_fee_pct' => '22.50',
            'ad_benchmark_pct' => '11.00',
            'return_benchmark_pct' => '9.00',
            'target_margin_pct' => '13.00',
            'wholesale_hpp_limit' => '2000.00',
            'effective_from' => $effectiveFrom,
            'created_by' => $admin?->id,
        ];

        // Global default (store_id = null)
        FeeSetting::updateOrCreate(
            ['store_id' => null, 'effective_from' => $effectiveFrom],
            $defaults
        );

        // Per-store initial fee settings for seeded stores
        foreach (Store::all() as $store) {
            FeeSetting::updateOrCreate(
                ['store_id' => $store->id, 'effective_from' => $effectiveFrom],
                $defaults
            );
        }
    }
}
