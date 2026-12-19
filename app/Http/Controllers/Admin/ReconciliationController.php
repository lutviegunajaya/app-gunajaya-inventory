<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReconcileSaveRequest;
use App\Http\Requests\Admin\ReconcileUploadRequest;
use App\Jobs\ProcessReconciliationImportJob;
use App\Models\DataTransfer;
use App\Models\Reconciliation;
use App\Services\ReconciliationService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ReconciliationController extends Controller
{
    public function __construct(
        private ReconciliationService $reconciliationService,
    ) {}

    public function index(): InertiaResponse
    {
        $history = Reconciliation::with('user:id,name')
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (Reconciliation $rec) => [
                'id' => $rec->id,
                'platform' => $rec->platform,
                'filename' => $rec->filename,
                'total_rows' => $rec->total_rows,
                'matched_count' => $rec->matched_count,
                'mismatch_count' => $rec->mismatch_count,
                'held_return_count' => $rec->held_return_count,
                'missing_in_app_count' => $rec->missing_in_app_count,
                'total_diff' => $rec->total_diff,
                'user_name' => $rec->user?->name ?? '-',
                'created_at' => $rec->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i') . ' WIB',
            ]);

        return Inertia::render('Admin/Reconciliation', [
            'history' => $history,
        ]);
    }

    public function upload(ReconcileUploadRequest $request): JsonResponse
    {
        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        $originalName = $file->getClientOriginalName();
        $platform = $request->validated('platform');

        $storedName = 'reconcile_' . Str::uuid() . '.' . $extension;
        $storedPath = Storage::disk('local')->putFileAs('imports', $file, $storedName);

        $transfer = DataTransfer::query()->create([
            'user_id' => $request->user()->id,
            'type' => DataTransfer::TYPE_RECONCILIATION_IMPORT,
            'status' => DataTransfer::STATUS_PENDING,
            'file_path' => $storedPath,
            'meta' => [
                'filename' => $originalName,
                'platform' => $platform,
            ],
        ]);

        ProcessReconciliationImportJob::dispatch(
            $transfer->id,
            $extension,
            $originalName,
            $platform
        );

        return response()->json([
            'data_transfer_id' => $transfer->id,
            'status' => $transfer->status,
        ], 202);
    }

    public function store(ReconcileSaveRequest $request): RedirectResponse
    {
        $this->reconciliationService->saveResult(
            $request->user(),
            $request->validated()
        );

        return back()->with('success', 'Hasil rekonsiliasi berhasil disimpan ke riwayat.');
    }

    public function export(Request $request): Response
    {
        $items = $request->input('items', []);
        $csv = $this->reconciliationService->exportMismatchCsv($items);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="selisih-rekonsiliasi-' . now('Asia/Jakarta')->format('Ymd-His') . '.csv"',
        ]);
    }
}
