<?php

namespace App\Jobs;

use App\Models\BulkImport;
use App\Services\OrderService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProcessBulkOrderImportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(
        public int $bulkImportId,
    ) {}

    public function handle(OrderService $orderService): void
    {
        /** @var BulkImport|null $bulkImport */
        $bulkImport = BulkImport::withoutGlobalScope('store')->find($this->bulkImportId);
        if (! $bulkImport) {
            return;
        }

        $payloadPath = "bulk-imports/payload_{$bulkImport->id}.json";
        if (! Storage::disk('local')->exists($payloadPath)) {
            return;
        }

        $payload = json_decode((string) Storage::disk('local')->get($payloadPath), true);
        $actorId = (int) ($payload['actor_id'] ?? $bulkImport->user_id);
        $validOrders = $payload['valid_orders'] ?? [];

        $successRows = 0;
        $additionalFailedRows = 0;

        foreach ($validOrders as $orderData) {
            $itemCount = count($orderData['items'] ?? []);
            try {
                $orderService->createOrder($orderData, $actorId);
                $successRows += $itemCount;
            } catch (Throwable) {
                $additionalFailedRows += $itemCount;
            }
        }

        $bulkImport->update([
            'success_count' => $successRows,
            'failed_count' => $bulkImport->failed_count + $additionalFailedRows,
        ]);

        Storage::disk('local')->delete($payloadPath);
    }
}
