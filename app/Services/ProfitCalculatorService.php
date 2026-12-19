<?php

namespace App\Services;

use App\Models\FeeSetting;
use App\Models\Order;

class ProfitCalculatorService
{
    public function __construct(
        protected PricingService $pricingService,
    ) {}

    /**
     * Calculate order profit, margin, and warning status from snapshot parameters (PRD 3.3 & 3.4).
     *
     * @return array{
     *     total_jual: float,
     *     total_hpp: float,
     *     platform_fee_amount: float,
     *     net_profit: float,
     *     margin_pct: float,
     *     warning_type: string,
     *     threshold_pct: float
     * }
     */
    public function calculate(
        float $totalJual,
        float $totalHpp,
        float $platformFeePct,
        float $marketplaceFixedFee,
        float $packingFee,
        float $adBenchmarkPct,
        float $returnBenchmarkPct,
        float $targetMarginPct,
        float $adCostAllocated = 0.0,
        bool $isAdSynced = false,
        float $returnLossTotal = 0.0,
    ): array {
        $platformFeeAmount = round($totalJual * ($platformFeePct / 100), 2);
        $netProfit = round(
            $totalJual
            - $totalHpp
            - $platformFeeAmount
            - $marketplaceFixedFee
            - $packingFee
            - $adCostAllocated
            - $returnLossTotal,
            2
        );

        $marginPct = $totalJual > 0
            ? round(($netProfit / $totalJual) * 100, 2)
            : 0.0;

        $thresholdPct = $isAdSynced
            ? round($targetMarginPct + $returnBenchmarkPct, 2)
            : round($targetMarginPct + $adBenchmarkPct + $returnBenchmarkPct, 2);

        $warningType = 'none';
        if ($netProfit < 0) {
            $warningType = 'negative_profit';
        } elseif ($marginPct < $thresholdPct) {
            $warningType = 'low_margin';
        }

        return [
            'total_jual' => round($totalJual, 2),
            'total_hpp' => round($totalHpp, 2),
            'platform_fee_amount' => $platformFeeAmount,
            'net_profit' => $netProfit,
            'margin_pct' => $marginPct,
            'warning_type' => $warningType,
            'threshold_pct' => $thresholdPct,
        ];
    }

    /**
     * Build snapshot array from an active FeeSetting.
     *
     * @return array<string, float|bool>
     */
    public function buildFeeSnapshot(FeeSetting $fee): array
    {
        return [
            'platform_fee_pct_snapshot' => (float) $fee->platform_fee_pct,
            'marketplace_fixed_fee_snapshot' => (float) $fee->marketplace_fixed_fee,
            'refund_fixed_fee_snapshot' => (bool) $fee->refund_fixed_fee_on_return,
            'packing_fee_snapshot' => (float) $fee->packing_fee,
            'ad_benchmark_pct_snapshot' => (float) $fee->ad_benchmark_pct,
            'return_benchmark_pct_snapshot' => (float) $fee->return_benchmark_pct,
            'target_margin_pct_snapshot' => (float) $fee->target_margin_pct,
        ];
    }

    /**
     * Recalculate profit for an existing Order using its stored fee snapshots.
     */
    public function recalculateOrder(Order $order, float $totalJual, float $totalHpp): array
    {
        return $this->calculate(
            totalJual: $totalJual,
            totalHpp: $totalHpp,
            platformFeePct: (float) $order->platform_fee_pct_snapshot,
            marketplaceFixedFee: (float) $order->marketplace_fixed_fee_snapshot,
            packingFee: (float) $order->packing_fee_snapshot,
            adBenchmarkPct: (float) $order->ad_benchmark_pct_snapshot,
            returnBenchmarkPct: (float) $order->return_benchmark_pct_snapshot,
            targetMarginPct: (float) $order->target_margin_pct_snapshot,
            adCostAllocated: (float) $order->ad_cost_allocated,
            isAdSynced: (bool) $order->is_ad_synced,
            returnLossTotal: (float) $order->return_loss_total,
        );
    }
}
