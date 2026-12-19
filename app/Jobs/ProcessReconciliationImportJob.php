<?php

namespace App\Jobs;

use App\Models\DataTransfer;
use App\Services\ReconciliationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProcessReconciliationImportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 600;

    public function __construct(
        public int $dataTransferId,
        public string $extension,
        public string $originalName,
        public string $platform,
    ) {}

    public function handle(ReconciliationService $reconciliationService): void
    {
        $transfer = DataTransfer::query()->find($this->dataTransferId);
        if (! $transfer || ! $transfer->file_path) {
            return;
        }

        $transfer->update(['status' => DataTransfer::STATUS_PROCESSING]);

        try {
            $fullPath = Storage::disk('local')->path($transfer->file_path);

            $result = $reconciliationService->processUpload(
                $fullPath,
                $this->extension,
                $this->originalName,
                $this->platform
            );

            $summary = $result['summary'] ?? [];
            $totalRows = (int) ($summary['total_rows'] ?? 0);
            $matchedCount = (int) ($summary['matched_count'] ?? 0);
            $mismatchCount = (int) ($summary['mismatch_count'] ?? 0);
            $missingCount = (int) ($summary['missing_in_app_count'] ?? 0);

            $transfer->update([
                'status' => DataTransfer::STATUS_COMPLETED,
                'total_rows' => $totalRows,
                'processed_rows' => $totalRows,
                'failed_rows' => $mismatchCount + $missingCount,
                'meta' => [
                    'filename' => $this->originalName,
                    'platform' => $this->platform,
                    'result' => $result,
                ],
                'completed_at' => now(),
            ]);

            // Clean up uploaded private import file after processing
            Storage::disk('local')->delete($transfer->file_path);
        } catch (Throwable $e) {
            $transfer->update([
                'status' => DataTransfer::STATUS_FAILED,
                'error_summary' => ['message' => $e->getMessage()],
                'completed_at' => now(),
            ]);

            throw $e;
        }
    }
}
