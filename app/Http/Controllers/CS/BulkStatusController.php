<?php

namespace App\Http\Controllers\CS;

use App\Http\Controllers\Controller;
use App\Http\Requests\CS\PreviewBulkStatusRequest;
use App\Models\BulkImport;
use App\Models\Store;
use App\Services\BulkStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BulkStatusController extends Controller
{
    public function __construct(
        private BulkStatusService $bulkStatusService
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $isAdmin = $user->role === 'admin';

        $stores = Store::query()
            ->when(! $isAdmin, fn ($q) => $q->whereHas('userStores', fn ($us) => $us->where('user_id', $user->id)))
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'platform']);

        $histories = BulkImport::query()
            ->with(['store:id,name', 'user:id,name'])
            ->whereIn('type', ['bulk_status', 'bulk_order'])
            ->orderByDesc('created_at')
            ->limit(20)
            ->get()
            ->map(fn (BulkImport $item) => [
                'id' => $item->id,
                'created_at' => $item->created_at?->timezone('Asia/Jakarta')->format('d M H.i'),
                'store_name' => $item->store?->name ?? '-',
                'type_label' => $item->type === 'bulk_status' ? 'Ubah status' : 'Bulk order',
                'filename' => $item->filename,
                'user_name' => $item->user?->name ?? '-',
                'success_count' => $item->success_count,
                'failed_count' => $item->failed_count,
                'has_errors' => (bool) $item->error_file_path,
            ]);

        return Inertia::render('CS/BulkStatus', [
            'stores' => $stores,
            'histories' => $histories,
        ]);
    }

    public function downloadTemplate(): StreamedResponse
    {
        return response()->streamDownload(function () {
            echo "no_pesanan,status\n";
            echo "2412160001,Pesanan Selesai\n";
            echo "5810099221,Retur\n";
        }, 'template_ubah_status.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function preview(PreviewBulkStatusRequest $request): JsonResponse
    {
        $result = $this->bulkStatusService->preview(
            $request->file('file'),
            (int) $request->validated('store_id'),
            $request->user()
        );

        return response()->json($result);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'filename' => ['required', 'string', 'max:255'],
            'total_rows' => ['required', 'integer', 'min:1'],
            'valid_rows' => ['required', 'array', 'min:1'],
            'failed_rows' => ['nullable', 'array'],
        ]);

        $bulkImport = $this->bulkStatusService->confirm($validated, $request->user());

        return back()->with('success', "{$bulkImport->success_count} baris status order sedang diproses ke antrean.");
    }

    public function downloadErrors(BulkImport $bulkImport): StreamedResponse
    {
        abort_unless($bulkImport->error_file_path && Storage::disk('local')->exists($bulkImport->error_file_path), 404);

        return Storage::disk('local')->download(
            $bulkImport->error_file_path,
            'baris_gagal_'.$bulkImport->id.'.csv'
        );
    }
}
