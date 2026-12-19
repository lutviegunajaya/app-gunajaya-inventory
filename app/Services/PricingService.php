<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\FeeSetting;
use Database\Seeders\AppSettingSeeder;
use InvalidArgumentException;

class PricingService
{
    /**
     * Resolve the active FeeSetting for a store (falls back to global setting).
     */
    public function getActiveFeeSetting(?int $storeId = null): FeeSetting
    {
        if ($storeId !== null) {
            $storeSetting = FeeSetting::query()
                ->where('store_id', $storeId)
                ->whereDate('effective_from', '<=', now()->toDateString())
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();

            if ($storeSetting) {
                return $storeSetting;
            }
        }

        $globalSetting = FeeSetting::query()
            ->whereNull('store_id')
            ->whereDate('effective_from', '<=', now()->toDateString())
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        if ($globalSetting) {
            return $globalSetting;
        }

        return new FeeSetting([
            'marketplace_fixed_fee' => 1250.00,
            'refund_fixed_fee_on_return' => true,
            'packing_fee' => 600.00,
            'platform_fee_pct' => 22.50,
            'ad_benchmark_pct' => 11.00,
            'return_benchmark_pct' => 9.00,
            'target_margin_pct' => 13.00,
            'wholesale_hpp_limit' => 2000.00,
        ]);
    }

    /**
     * Compute the dynamic divisor: 1 - (platform + ad_benchmark + return_benchmark + target_margin).
     */
    public function calculateDivisor(FeeSetting $fee): float
    {
        $totalPct = (float) $fee->platform_fee_pct
            + (float) $fee->ad_benchmark_pct
            + (float) $fee->return_benchmark_pct
            + (float) $fee->target_margin_pct;

        $divisor = round(1 - ($totalPct / 100), 6);

        if ($divisor <= 0) {
            throw new InvalidArgumentException('Total persentase potongan dan target margin harus kurang dari 100%.');
        }

        return $divisor;
    }

    /**
     * Compute margin warning thresholds from fee settings (PRD 3.4).
     *
     * @return array{before_ad_sync: float, after_ad_sync: float}
     */
    public function getMarginThresholds(FeeSetting $fee): array
    {
        return [
            'before_ad_sync' => round(
                (float) $fee->target_margin_pct + (float) $fee->ad_benchmark_pct + (float) $fee->return_benchmark_pct,
                2
            ),
            'after_ad_sync' => round(
                (float) $fee->target_margin_pct + (float) $fee->return_benchmark_pct,
                2
            ),
        ];
    }

    /**
     * Round price to Rp100 (nearest or ceil).
     */
    public function roundTo100(float $amount, string $mode = 'nearest'): int
    {
        if ($mode === 'ceil') {
            return (int) (ceil($amount / 100) * 100);
        }

        return (int) (round($amount / 100) * 100);
    }

    /**
     * Calculate suggested price for a given HPP (PRD 3.2 & 3.5).
     *
     * @return array{
     *     is_wholesale: bool,
     *     suggested_price: int,
     *     default_min_qty: int,
     *     divisor: float,
     *     fixed_total: float,
     *     tiers: list<array<string, mixed>>
     * }
     */
    public function calculateSuggestedPrices(float $hpp, ?int $storeId = null): array
    {
        $fee = $this->getActiveFeeSetting($storeId);
        $divisor = $this->calculateDivisor($fee);
        $fixedTotal = (float) $fee->marketplace_fixed_fee + (float) $fee->packing_fee;
        $hppLimit = (float) AppSetting::getValue('wholesale_hpp_limit', (float) $fee->wholesale_hpp_limit);

        if ($hpp >= $hppLimit) {
            $suggestedPrice = $this->roundTo100(($hpp + $fixedTotal) / $divisor, 'nearest');

            return [
                'is_wholesale' => false,
                'suggested_price' => $suggestedPrice,
                'default_min_qty' => 1,
                'divisor' => $divisor,
                'fixed_total' => $fixedTotal,
                'tiers' => [],
            ];
        }

        $tiersConfig = AppSetting::getValue(
            'wholesale_tiers',
            AppSettingSeeder::defaultValues()['wholesale_tiers']
        );

        $tiers = [];
        $defaultSuggested = 0;
        $defaultMinQty = 3;

        foreach ($tiersConfig as $tier) {
            $n = max(1, (float) ($tier['divisor'] ?? 1));
            $rounding = (string) ($tier['rounding'] ?? 'nearest');
            $price = $this->roundTo100(($hpp + ($fixedTotal / $n)) / $divisor, $rounding);

            $row = [
                'tier' => (int) ($tier['tier'] ?? 1),
                'label' => (string) ($tier['label'] ?? 'Tier'),
                'min_qty' => (int) ($tier['min_qty'] ?? 1),
                'max_qty' => $tier['max_qty'] !== null ? (int) $tier['max_qty'] : null,
                'display_qty' => (string) ($tier['display_qty'] ?? ''),
                'divisor' => $n,
                'rounding' => $rounding,
                'is_default' => (bool) ($tier['is_default'] ?? false),
                'price_per_pcs' => $price,
            ];

            if ($row['is_default']) {
                $defaultSuggested = $price;
                $defaultMinQty = $row['min_qty'];
            }

            $tiers[] = $row;
        }

        if ($defaultSuggested === 0 && count($tiers) > 0) {
            $defaultSuggested = $tiers[0]['price_per_pcs'];
            $defaultMinQty = $tiers[0]['min_qty'];
        }

        return [
            'is_wholesale' => true,
            'suggested_price' => $defaultSuggested,
            'default_min_qty' => $defaultMinQty,
            'divisor' => $divisor,
            'fixed_total' => $fixedTotal,
            'tiers' => $tiers,
        ];
    }
}
