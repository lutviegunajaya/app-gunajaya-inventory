<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\FeeSetting;
use App\Models\Store;
use Database\Seeders\AppSettingSeeder;
use Illuminate\Support\Facades\DB;

class SettingsService
{
    public function __construct(
        protected AuditLogService $auditLog,
        protected PricingService $pricingService,
    ) {}

    /**
     * Get all global app settings merged with defaults.
     *
     * @return array<string, mixed>
     */
    public function getGlobalSettings(): array
    {
        $defaults = AppSettingSeeder::defaultValues();
        $stored = AppSetting::query()->pluck('value', 'key')->all();

        return array_merge($defaults, $stored);
    }

    /**
     * Get the latest global fee setting (where store_id is null).
     */
    public function getGlobalFeeSetting(): ?FeeSetting
    {
        return FeeSetting::query()
            ->whereNull('store_id')
            ->latest('effective_from')
            ->first();
    }

    /**
     * Save per-store (or global) fee setting as a new effective-dated record and audit log it.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateFeeSetting(?int $storeId, array $data, int $userId): FeeSetting
    {
        return DB::transaction(function () use ($storeId, $data, $userId): FeeSetting {
            $previous = $this->pricingService->getActiveFeeSetting($storeId);
            $effectiveFrom = $data['effective_from'] ?? now()->toDateString();

            $setting = FeeSetting::query()->updateOrCreate(
                [
                    'store_id' => $storeId,
                    'effective_from' => $effectiveFrom,
                ],
                [
                    'marketplace_fixed_fee' => $data['marketplace_fixed_fee'],
                    'refund_fixed_fee_on_return' => (bool) $data['refund_fixed_fee_on_return'],
                    'packing_fee' => $data['packing_fee'],
                    'platform_fee_pct' => $data['platform_fee_pct'],
                    'ad_benchmark_pct' => $data['ad_benchmark_pct'],
                    'return_benchmark_pct' => $data['return_benchmark_pct'],
                    'target_margin_pct' => $data['target_margin_pct'],
                    'wholesale_hpp_limit' => $data['wholesale_hpp_limit'] ?? $previous->wholesale_hpp_limit,
                    'created_by' => $userId,
                ]
            );

            $this->auditLog->log(
                action: 'fee_setting.updated',
                tableName: 'fee_settings',
                recordId: $setting->id,
                oldValues: $previous->exists ? $previous->only([
                    'store_id', 'marketplace_fixed_fee', 'refund_fixed_fee_on_return',
                    'packing_fee', 'platform_fee_pct', 'ad_benchmark_pct',
                    'return_benchmark_pct', 'target_margin_pct', 'wholesale_hpp_limit', 'effective_from',
                ]) : null,
                newValues: $setting->only([
                    'store_id', 'marketplace_fixed_fee', 'refund_fixed_fee_on_return',
                    'packing_fee', 'platform_fee_pct', 'ad_benchmark_pct',
                    'return_benchmark_pct', 'target_margin_pct', 'wholesale_hpp_limit', 'effective_from',
                ]),
                userId: $userId,
            );

            return $setting;
        });
    }

    /**
     * Copy active fee setting from source store to one or more target stores.
     *
     * @param  list<int>  $targetStoreIds
     */
    public function copyFeeSettingToStores(int $sourceStoreId, array $targetStoreIds, int $userId): int
    {
        return DB::transaction(function () use ($sourceStoreId, $targetStoreIds, $userId): int {
            $source = $this->pricingService->getActiveFeeSetting($sourceStoreId);
            $effectiveFrom = now()->toDateString();
            $copied = 0;

            $validTargets = Store::query()
                ->whereIn('id', $targetStoreIds)
                ->where('id', '!=', $sourceStoreId)
                ->pluck('id');

            foreach ($validTargets as $targetId) {
                $setting = FeeSetting::query()->updateOrCreate(
                    [
                        'store_id' => $targetId,
                        'effective_from' => $effectiveFrom,
                    ],
                    [
                        'marketplace_fixed_fee' => $source->marketplace_fixed_fee,
                        'refund_fixed_fee_on_return' => $source->refund_fixed_fee_on_return,
                        'packing_fee' => $source->packing_fee,
                        'platform_fee_pct' => $source->platform_fee_pct,
                        'ad_benchmark_pct' => $source->ad_benchmark_pct,
                        'return_benchmark_pct' => $source->return_benchmark_pct,
                        'target_margin_pct' => $source->target_margin_pct,
                        'wholesale_hpp_limit' => $source->wholesale_hpp_limit,
                        'created_by' => $userId,
                    ]
                );

                $this->auditLog->log(
                    action: 'fee_setting.copied',
                    tableName: 'fee_settings',
                    recordId: $setting->id,
                    oldValues: ['source_store_id' => $sourceStoreId],
                    newValues: ['target_store_id' => $targetId, 'effective_from' => $effectiveFrom],
                    userId: $userId,
                );

                $copied++;
            }

            return $copied;
        });
    }

    /**
     * Update global app settings (thresholds, wholesale tiers, return rules).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateGlobalSettings(array $data, int $userId): void
    {
        DB::transaction(function () use ($data, $userId): void {
            $oldSettings = $this->getGlobalSettings();
            $allowedKeys = array_keys(AppSettingSeeder::defaultValues());

            foreach ($data as $key => $value) {
                if (! in_array($key, $allowedKeys, true)) {
                    continue;
                }

                AppSetting::setValue($key, $value, $userId);
            }

            $newSettings = $this->getGlobalSettings();

            $this->auditLog->log(
                action: 'app_setting.updated',
                tableName: 'app_settings',
                recordId: null,
                oldValues: $oldSettings,
                newValues: $newSettings,
                userId: $userId,
            );
        });
    }
}
