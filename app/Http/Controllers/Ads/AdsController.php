<?php

namespace App\Http\Controllers\Ads;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ads\ImportAdSpendRequest;
use App\Http\Requests\Ads\StoreAdCostRequest;
use App\Models\AdCost;
use App\Models\Store;
use App\Models\User;
use App\Services\AdReportService;
use App\Services\AdSyncService;
use App\Services\SpreadsheetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdsController extends Controller
{
    public function __construct(
        protected AdSyncService $adSyncService,
        protected AdReportService $adReportService,
        protected SpreadsheetService $spreadsheetService,
    ) {}

    /**
     * Layar 9: Iklan (Admin & Operator Iklan).
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $adDate = $request->string('ad_date')->toString() ?: now('Asia/Jakarta')->toDateString();
        $operatorId = $request->integer('operator_id') ?: null;

        $data = $this->adReportService->getDailyAdsData($user, $adDate, $operatorId);
        $stores = $this->adReportService->getAccessibleStores($user);
        $operators = $user->role === 'admin'
            ? User::where('role', 'operator_iklan')->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            : collect();

        return Inertia::render('Ads/Index', [
            'adDate' => $adDate,
            'operatorId' => $operatorId,
            'operators' => $operators,
            'stores' => $stores->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'platform' => $s->platform]),
            'rows' => $data['rows'],
            'summary' => $data['summary'],
            'alerts' => $data['alerts'],
        ]);
    }

    /**
     * Layar 34: Dashboard Operator Iklan.
     */
    public function dashboard(Request $request): Response
    {
        $period = $request->string('period')->toString() ?: 'month';
        $sortBy = $request->string('sort_by')->toString() ?: 'profit';

        $data = $this->adReportService->getOperatorDashboard($request->user(), $period, $sortBy);

        return Inertia::render('Ads/Dashboard', [
            'dashboard' => $data,
            'sortBy' => $sortBy,
        ]);
    }

    /**
     * Layar 43 & 36: Input Manual Spend & Impor CSV Spend.
     */
    public function spendInput(Request $request): Response
    {
        $user = $request->user();
        $stores = $this->adReportService->getAccessibleStores($user);
        $tab = $request->string('tab')->toString() ?: 'manual';

        $history = AdCost::with(['store:id,name,platform', 'user:id,name'])
            ->whereIn('store_id', $stores->pluck('id'))
            ->orderByDesc('ad_date')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return Inertia::render('Ads/SpendInput', [
            'activeTab' => $tab,
            'stores' => $stores->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'platform' => $s->platform]),
            'defaultAdDate' => now('Asia/Jakarta')->subDay()->toDateString(),
            'todayDate' => now('Asia/Jakarta')->toDateString(),
            'history' => $history,
        ]);
    }

    /**
     * Live preview of proportional ad impact (Layar 43).
     */
    public function previewImpact(Request $request): JsonResponse
    {
        $request->validate([
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'ad_date' => ['required', 'date'],
            'spend' => ['required', 'numeric', 'min:0'],
        ]);

        $preview = $this->adSyncService->previewImpact(
            $request->integer('store_id'),
            $request->string('ad_date')->toString(),
            (float) $request->input('spend')
        );

        return response()->json($preview);
    }

    /**
     * Store manual ad spend and dispatch sync job.
     */
    public function storeSpend(StoreAdCostRequest $request): RedirectResponse
    {
        $this->adSyncService->saveAdCost($request->validated(), $request->user(), 'manual');

        return back()->with('success', 'Spend iklan berhasil disimpan dan sinkronisasi order sedang diproses.');
    }

    /**
     * Layar 36: Impor CSV Spend.
     */
    public function importCsv(ImportAdSpendRequest $request): JsonResponse
    {
        $user = $request->user();
        $accessibleIds = $this->adReportService->getAccessibleStores($user)->pluck('id')->all();
        $storesByName = Store::where('is_active', true)->get()->keyBy(fn ($s) => mb_strtolower(trim($s->name)));

        $rows = $this->spreadsheetService->parseUploadedFile($request->file('file'));
        $validRows = [];
        $failedRows = [];
        $savedCount = 0;

        foreach ($rows as $index => $row) {
            $rowNum = $index + 1;
            $adDate = trim((string) ($row['tanggal_iklan'] ?? ''));
            $storeName = trim((string) ($row['toko'] ?? ''));
            $spendRaw = $row['spend'] ?? null;
            $omzetIklan = $row['omzet_iklan'] ?? null;

            $store = $storesByName->get(mb_strtolower($storeName));
            if (! $store) {
                $failedRows[] = ['row' => $rowNum, 'toko' => $storeName, 'ad_date' => $adDate, 'spend' => $spendRaw, 'reason' => 'Toko tidak dikenal'];
                continue;
            }

            if ($user->role === 'operator_iklan' && ! in_array($store->id, $accessibleIds, true)) {
                $failedRows[] = ['row' => $rowNum, 'toko' => $storeName, 'ad_date' => $adDate, 'spend' => $spendRaw, 'reason' => 'Toko dikelola operator lain'];
                continue;
            }

            if (! is_numeric($spendRaw) || (float) $spendRaw < 0) {
                $failedRows[] = ['row' => $rowNum, 'toko' => $storeName, 'ad_date' => $adDate, 'spend' => $spendRaw, 'reason' => 'Spend negatif atau tidak valid'];
                continue;
            }

            $payload = [
                'store_id' => $store->id,
                'ad_date' => $adDate,
                'spend' => (float) $spendRaw,
                'marketplace_reported_gmv' => is_numeric($omzetIklan) ? (float) $omzetIklan : null,
            ];

            $this->adSyncService->saveAdCost($payload, $user, 'csv');
            $savedCount++;
            $validRows[] = ['row' => $rowNum, 'toko' => $store->name, 'platform' => $store->platform, 'ad_date' => $adDate, 'spend' => (float) $spendRaw];
        }

        return response()->json([
            'saved_count' => $savedCount,
            'failed_count' => count($failedRows),
            'valid_rows' => $validRows,
            'failed_rows' => $failedRows,
        ]);
    }

    /**
     * Download CSV template for ad spend import.
     */
    public function downloadTemplate(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['tanggal_iklan', 'toko', 'platform', 'spend', 'omzet_iklan']);
            fputcsv($out, [now('Asia/Jakarta')->subDay()->toDateString(), 'Arshad Motor', 'shopee', '450000', '5100000']);
            fclose($out);
        }, 'template_impor_spend_iklan.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * Layar 44: Rekap Toko (read-only).
     */
    public function storeRecap(Request $request): Response
    {
        $granularity = $request->string('granularity')->toString() ?: 'month';
        $refDate = $request->string('ref_date')->toString() ?: null;
        $storeId = $request->integer('store_id') ?: null;
        $platform = $request->string('platform')->toString() ?: 'all';

        $recap = $this->adReportService->getStoreRecap($request->user(), $granularity, $refDate, $storeId, $platform);
        $stores = $this->adReportService->getAccessibleStores($request->user());

        return Inertia::render('Ads/StoreRecap', [
            'recap' => $recap,
            'stores' => $stores->map(fn ($s) => ['id' => $s->id, 'name' => $s->name]),
            'selectedStoreId' => $storeId,
            'selectedPlatform' => $platform,
        ]);
    }

    /**
     * Layar 26: Laporan Mingguan Iklan (Admin).
     */
    public function weeklyReport(Request $request): Response
    {
        $startDate = $request->string('start_date')->toString() ?: null;
        $report = $this->adReportService->getWeeklyReport($startDate);

        return Inertia::render('Ads/WeeklyReport', [
            'report' => $report,
        ]);
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'ad_cost_ids' => ['required', 'array', 'min:1'],
            'ad_cost_ids.*' => ['integer', 'exists:ad_costs,id'],
        ]);

        $ids = array_values(array_unique($validated['ad_cost_ids']));
        $deletedCount = 0;

        \Illuminate\Support\Facades\DB::transaction(function () use ($ids, $user, &$deletedCount) {
            $adCosts = AdCost::whereIn('id', $ids)->get();

            foreach ($adCosts as $adCost) {
                if ($user->role === 'operator_iklan' && ! $user->canAccessStore($adCost->store_id)) {
                    abort(403, 'Anda tidak memiliki akses ke toko ini.');
                }
                $adCost->delete();
                $deletedCount++;
            }
        });

        app(\App\Services\CacheInvalidationService::class)->bump(
            \App\Services\CacheInvalidationService::DOMAIN_ADS,
            \App\Services\CacheInvalidationService::DOMAIN_ORDERS
        );

        return back()->with('success', "{$deletedCount} data biaya iklan berhasil dihapus.");
    }
}
