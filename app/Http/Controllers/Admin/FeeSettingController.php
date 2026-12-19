<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CopyFeeSettingRequest;
use App\Http\Requests\Admin\UpdateFeeSettingRequest;
use App\Http\Requests\Admin\UpdateGlobalSettingsRequest;
use App\Models\Courier;
use App\Models\Store;
use App\Services\PricingService;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FeeSettingController extends Controller
{
    public function __construct(
        protected SettingsService $settingsService,
        protected PricingService $pricingService,
    ) {}

    public function index(Request $request): Response
    {
        $stores = Store::query()
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get(['id', 'name', 'platform', 'is_active']);

        $selectedStoreId = $request->integer('store_id') ?: ($stores->first()?->id);
        $activeFee = $this->pricingService->getActiveFeeSetting($selectedStoreId);
        $globalFee = $this->pricingService->getActiveFeeSetting(null);
        $globalSettings = $this->settingsService->getGlobalSettings();
        $divisor = $this->pricingService->calculateDivisor($activeFee);
        $thresholds = $this->pricingService->getMarginThresholds($activeFee);

        // Live preview of wholesale prices for sample HPP Rp1.000
        $sampleWholesale = $this->pricingService->calculateSuggestedPrices(1000, $selectedStoreId);

        $couriers = Courier::query()
            ->where('is_active', true)
            ->orderBy('official_name')
            ->get(['id', 'official_name', 'pickup_sessions', 'ready_before_minutes']);

        return Inertia::render('Admin/Settings/Index', [
            'stores' => $stores,
            'selectedStoreId' => $selectedStoreId,
            'activeFee' => $activeFee,
            'globalFee' => $globalFee,
            'globalSettings' => $globalSettings,
            'divisor' => $divisor,
            'thresholds' => $thresholds,
            'sampleWholesale' => $sampleWholesale,
            'couriers' => $couriers,
        ]);
    }

    public function updateFee(UpdateFeeSettingRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $storeId = isset($validated['store_id']) ? (int) $validated['store_id'] : null;

        $this->settingsService->updateFeeSetting($storeId, $validated, $request->user()->id);

        return back()->with('success', 'Parameter biaya berhasil disimpan. Perubahan hanya memengaruhi order berikutnya.');
    }

    public function copyFee(CopyFeeSettingRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $copied = $this->settingsService->copyFeeSettingToStores(
            (int) $validated['source_store_id'],
            array_map('intval', $validated['target_store_ids']),
            $request->user()->id,
        );

        return back()->with('success', "Parameter biaya berhasil disalin ke {$copied} toko.");
    }

    public function updateGlobal(UpdateGlobalSettingsRequest $request): RedirectResponse
    {
        $this->settingsService->updateGlobalSettings($request->validated(), $request->user()->id);

        return back()->with('success', 'Pengaturan global berhasil diperbarui.');
    }
}
