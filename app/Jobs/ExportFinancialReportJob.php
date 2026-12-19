<?php

namespace App\Jobs;

use App\Models\DataTransfer;
use App\Models\User;
use App\Services\ReportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ExportFinancialReportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 600;

    /**
     * @param array<string, mixed> $filters
     */
    public function __construct(
        public int $dataTransferId,
        public array $filters = [],
        public string $format = 'xlsx',
    ) {}

    public function handle(ReportService $reportService): void
    {
        $transfer = DataTransfer::query()->find($this->dataTransferId);
        if (! $transfer) {
            return;
        }

        $transfer->update(['status' => DataTransfer::STATUS_PROCESSING]);

        try {
            $user = User::query()->findOrFail($transfer->user_id);
            $file = $reportService->exportAdminFinancialReport($this->filters, $this->format, $user);

            $filename = $file['filename'];
            $relativePath = 'exports/' . $transfer->id . '_' . $filename;

            Storage::disk('local')->put($relativePath, $file['content']);

            $transfer->update([
                'status' => DataTransfer::STATUS_COMPLETED,
                'file_path' => $relativePath,
                'meta' => array_merge($transfer->meta ?? [], ['filename' => $filename]),
                'completed_at' => now(),
            ]);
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
