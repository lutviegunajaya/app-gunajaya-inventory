<?php

namespace App\Http\Controllers;

use App\Models\DataTransfer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataTransferController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $type = $request->query('type');

        $transfers = DataTransfer::query()
            ->when(! $user->isAdmin(), fn ($q) => $q->where('user_id', $user->id))
            ->when($type, fn ($q) => $q->where('type', $type))
            ->latest()
            ->limit(15)
            ->get()
            ->map(fn (DataTransfer $t) => $this->formatTransfer($t));

        return response()->json(['transfers' => $transfers]);
    }

    public function show(Request $request, DataTransfer $dataTransfer): JsonResponse
    {
        $this->authorizeAccess($request, $dataTransfer);

        return response()->json($this->formatTransfer($dataTransfer));
    }

    public function download(Request $request, DataTransfer $dataTransfer): StreamedResponse
    {
        $this->authorizeAccess($request, $dataTransfer);

        if (
            $dataTransfer->status !== DataTransfer::STATUS_COMPLETED
            || ! $dataTransfer->file_path
            || ! Storage::disk('local')->exists($dataTransfer->file_path)
        ) {
            abort(404, 'File hasil proses tidak ditemukan atau belum selesai.');
        }

        $filename = $dataTransfer->meta['filename'] ?? basename($dataTransfer->file_path);

        return Storage::disk('local')->download($dataTransfer->file_path, $filename);
    }

    private function authorizeAccess(Request $request, DataTransfer $dataTransfer): void
    {
        $user = $request->user();
        if (! $user->isAdmin() && (int) $dataTransfer->user_id !== (int) $user->id) {
            abort(403, 'Anda tidak memiliki akses ke proses ini.');
        }
    }

    private function formatTransfer(DataTransfer $t): array
    {
        $hasFile = $t->status === DataTransfer::STATUS_COMPLETED
            && $t->file_path !== null
            && str_starts_with($t->file_path, 'exports/')
            && Storage::disk('local')->exists($t->file_path);

        return [
            'id' => $t->id,
            'user_id' => $t->user_id,
            'type' => $t->type,
            'status' => $t->status,
            'total_rows' => $t->total_rows,
            'processed_rows' => $t->processed_rows,
            'failed_rows' => $t->failed_rows,
            'error_summary' => $t->error_summary,
            'meta' => $t->meta,
            'has_download' => $hasFile,
            'download_url' => $hasFile ? route('data-transfers.download', $t->id) : null,
            'completed_at' => $t->completed_at?->toIso8601String(),
            'created_at' => $t->created_at?->toIso8601String(),
        ];
    }
}
