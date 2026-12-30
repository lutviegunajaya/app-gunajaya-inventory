<?php

namespace App\Http\Controllers\CS;

use App\Http\Controllers\Controller;
use App\Http\Requests\CS\PreviewBulkOrderRequest;
use App\Jobs\ProcessBulkOrderImportJob;
use App\Models\BulkImport;
use App\Models\Order;
use App\Models\Store;
use App\Services\BulkOrderService;
use App\Services\OrderUpsertService;
use App\Services\SpreadsheetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BulkOrderController extends Controller
{
    public function __construct(
        protected SpreadsheetService $spreadsheet,
        protected BulkOrderService $bulkOrderService,
        protected OrderUpsertService $orderUpsertService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('create', Order::class);

        $user = $request->user();
        $storeIds = $user->accessibleStoreIds();

        $stores = Store::query()
            ->whereIn('id', $storeIds)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'platform', 'sync_mode']);

        $imports = BulkImport::query()
            ->with(['user:id,name', 'store:id,name,platform'])
            ->where('type', 'bulk_order')
            ->orderByDesc('created_at')
            ->limit(15)
            ->get()
            ->map(fn (BulkImport $imp) => [
                'id' => $imp->id,
                'filename' => $imp->filename,
                'store_name' => $imp->store?->name ?? '-',
                'user_name' => $imp->user?->name ?? '-',
                'total_rows' => $imp->total_rows,
                'success_count' => $imp->success_count,
                'failed_count' => $imp->failed_count,
                'has_error_file' => $imp->error_file_path !== null && Storage::disk('local')->exists($imp->error_file_path),
                'created_at' => $imp->created_at?->toIso8601String(),
            ]);

        return Inertia::render('CS/BulkOrder', [
            'stores' => $stores,
            'imports' => $imports,
            'is_admin' => $user->isAdmin(),
        ]);
    }

    public function downloadTemplate(Request $request): HttpResponse
    {
        Gate::authorize('create', Order::class);

        $format = strtolower((string) $request->query('format', 'csv'));
        $platform = strtolower((string) $request->query('platform', 'internal'));

        if ($platform === 'shopee') {
            $headers = ['no_pesanan', 'nomor_referensi_sku', 'jumlah', 'harga_setelah_diskon', 'nama_penerima', 'opsi_pengiriman', 'no_resi', 'catatan_dari_pembeli'];
            $sampleRows = [
                ['241216SHOPEE01', 'SKU-001', 2, 125000, 'Budi', 'SPX Express', 'SPXID001', ''],
            ];
            $filenameBase = 'template_bulk_order_shopee';
        } elseif ($platform === 'tiktok_shop') {
            $headers = ['order_id', 'seller_sku', 'quantity', 'sku_subtotal_after_discount', 'recipient', 'shipping_provider_name', 'tracking_id', 'buyer_message'];
            $sampleRows = [
                ['577012345678901234', 'SKU-001', 1, 119000, 'Sari', 'J&T Express', 'JT123456', 'Hadiah'],
            ];
            $filenameBase = 'template_bulk_order_tiktok';
        } else {
            $headers = ['no_pesanan', 'sku', 'qty', 'harga_jual', 'nama_penerima', 'kurir', 'no_resi', 'catatan'];
            $sampleRows = [
                ['2412160001', 'SKU-001', 2, 125000, 'Budi', 'SPX', '', ''],
                ['2412160001', 'SKU-014', 1, 89000, 'Budi', 'SPX', '', ''],
                ['5810099221', 'SKU-001', 1, 119000, 'Sari', 'J&T', 'JP123456', 'Hadiah'],
            ];
            $filenameBase = 'template_bulk_order';
        }

        if ($format === 'xlsx') {
            $binary = $this->spreadsheet->generateXlsx($headers, $sampleRows);

            return response($binary, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => "attachment; filename=\"{$filenameBase}.xlsx\"",
            ]);
        }

        $csv = $this->spreadsheet->generateCsv($headers, $sampleRows);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filenameBase}.csv\"",
        ]);
    }

    public function preview(PreviewBulkOrderRequest $request): JsonResponse
    {
        $store = Store::query()->findOrFail($request->integer('store_id'));

        $this->orderUpsertService->assertCanCreateOrder(
            store: $store,
            dataSource: 'csv_import',
            actor: $request->user(),
            adminOverride: $request->boolean('admin_override'),
            overrideReason: $request->input('override_reason'),
            logAudit: false,
        );

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        $autoFill = $request->boolean('auto_fill_suggested_price');

        $parsed = $this->spreadsheet->parseFile($file->getRealPath(), $ext, 2000);
        $validation = $this->bulkOrderService->validateRows($store, $parsed['rows'], $autoFill);

        $token = (string) Str::uuid();
        Storage::disk('local')->put("bulk-imports/preview_{$token}.json", json_encode([
            'user_id' => (int) $request->user()->id,
            'store_id' => $store->id,
            'filename' => $file->getClientOriginalName(),
            'validation' => $validation,
        ], JSON_THROW_ON_ERROR));

        return response()->json([
            'preview_token' => $token,
            'filename' => $file->getClientOriginalName(),
            'store_id' => $store->id,
            'store_name' => $store->name,
            'total_rows' => $validation['total_rows'],
            'valid_rows' => $validation['valid_rows'],
            'failed_rows' => $validation['failed_rows'],
            'valid_orders_count' => $validation['valid_orders_count'],
            'failed_orders_count' => $validation['failed_orders_count'],
            'rows' => array_map(static fn (array $r) => [
                'row_number' => $r['row_number'],
                'no_pesanan' => $r['no_pesanan'],
                'sku' => $r['sku'],
                'qty' => $r['qty'],
                'harga_jual' => $r['harga_jual'],
                'nama_penerima' => $r['nama_penerima'],
                'kurir' => $r['kurir'],
                'is_valid' => $r['is_valid'],
                'error' => $r['error'],
            ], $validation['rows']),
        ]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $request->validate([
            'preview_token' => ['required', 'string'],
            'admin_override' => ['nullable', 'boolean'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $token = (string) $request->input('preview_token');
        $previewPath = "bulk-imports/preview_{$token}.json";

        if (! Storage::disk('local')->exists($previewPath)) {
            throw ValidationException::withMessages([
                'preview_token' => 'Sesi pratinjau impor sudah kedaluwarsa. Silakan unggah ulang file.',
            ]);
        }

        $cached = json_decode((string) Storage::disk('local')->get($previewPath), true);
        if ((int) ($cached['user_id'] ?? 0) !== (int) $request->user()->id) {
            abort(403);
        }

        $store = Store::query()->findOrFail((int) $cached['store_id']);
        Gate::authorize('create', [Order::class, $store->id]);

        $adminOverride = $request->boolean('admin_override');
        $overrideReason = $request->input('override_reason');

        $this->orderUpsertService->assertCanCreateOrder(
            store: $store,
            dataSource: 'csv_import',
            actor: $request->user(),
            adminOverride: $adminOverride,
            overrideReason: $overrideReason,
            logAudit: true,
        );

        $bulkImport = $this->bulkOrderService->createImportRecord(
            $store,
            (int) $request->user()->id,
            (string) $cached['filename'],
            $cached['validation'],
            $adminOverride,
            $overrideReason,
        );

        Storage::disk('local')->delete($previewPath);

        ProcessBulkOrderImportJob::dispatch($bulkImport->id);

        $fresh = $bulkImport->fresh();

        return response()->json([
            'bulk_import_id' => $fresh->id,
            'total_rows' => $fresh->total_rows,
            'success_count' => $fresh->success_count,
            'failed_count' => $fresh->failed_count,
            'has_error_file' => $fresh->error_file_path !== null,
        ]);
    }

    public function status(Request $request, BulkImport $bulkImport): JsonResponse
    {
        if (! $request->user()->canAccessStore((int) $bulkImport->store_id)) {
            abort(403);
        }

        return response()->json([
            'id' => $bulkImport->id,
            'total_rows' => $bulkImport->total_rows,
            'success_count' => $bulkImport->success_count,
            'failed_count' => $bulkImport->failed_count,
            'has_error_file' => $bulkImport->error_file_path !== null && Storage::disk('local')->exists($bulkImport->error_file_path),
        ]);
    }

    public function downloadErrors(Request $request, BulkImport $bulkImport): StreamedResponse
    {
        if (! $request->user()->canAccessStore((int) $bulkImport->store_id)) {
            abort(403);
        }

        if (! $bulkImport->error_file_path || ! Storage::disk('local')->exists($bulkImport->error_file_path)) {
            abort(404);
        }

        return Storage::disk('local')->download(
            $bulkImport->error_file_path,
            "baris_gagal_impor_{$bulkImport->id}.csv",
            ['Content-Type' => 'text/csv; charset=UTF-8']
        );
    }

    public function downloadPreviewErrors(Request $request): HttpResponse
    {
        Gate::authorize('create', Order::class);

        $token = (string) $request->query('token', '');
        $previewPath = "bulk-imports/preview_{$token}.json";

        if ($token === '' || ! Storage::disk('local')->exists($previewPath)) {
            abort(404);
        }

        $cached = json_decode((string) Storage::disk('local')->get($previewPath), true);
        if ((int) ($cached['user_id'] ?? 0) !== (int) $request->user()->id) {
            abort(403);
        }

        $failedRows = $cached['validation']['failed_export_rows'] ?? [];
        $csv = $this->spreadsheet->generateCsv(
            ['no_pesanan', 'sku', 'qty', 'harga_jual', 'nama_penerima', 'kurir', 'no_resi', 'catatan', 'alasan_gagal'],
            $failedRows
        );

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="baris_gagal_pratinjau.csv"',
        ]);
    }
}
