<?php

namespace App\Jobs;

use App\Models\BulkImport;
use App\Services\AuditLogService;
use App\Services\OrderUpsertService;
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

    public function handle(OrderUpsertService $orderUpsertService, AuditLogService $auditLogService): void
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
        $adminOverride = (bool) ($payload['admin_override'] ?? false);
        $overrideReason = isset($payload['override_reason']) ? (string) $payload['override_reason'] : null;
        $validOrders = $payload['valid_orders'] ?? [];

        $successRows = 0;
        $additionalFailedRows = 0;

        foreach ($validOrders as $orderData) {
            $itemCount = count($orderData['items'] ?? []);
            try {
                $orderUpsertService->upsertOrder(
                    data: array_merge($orderData, ['data_source' => 'csv_import']),
                    actorId: $actorId,
                    adminOverride: $adminOverride,
                    overrideReason: $overrideReason,
                    logOverrideAudit: false,
                );
                $successRows += $itemCount;
            } catch (Throwable) {
                $additionalFailedRows += $itemCount;
            }
        }

        $bulkImport->update([
            'success_count' => $successRows,
            'failed_count' => $bulkImport->failed_count + $additionalFailedRows,
        ]);

        if ($additionalFailedRows > 0) {
            $auditLogService->log(
                action: 'bulk_order_import_partial_failure',
                tableName: 'bulk_imports',
                recordId: $bulkImport->id,
                oldValues: null,
                newValues: [
                    'store_id' => $bulkImport->store_id,
                    'success_rows' => $successRows,
                    'additional_failed_rows' => $additionalFailedRows,
                    'total_failed_rows' => $bulkImport->failed_count + $additionalFailedRows,
                ],
                reason: 'Sebagian baris impor massal gagal saat eksekusi job (stok tidak cukup / duplikat resi / validasi).',
                userId: $actorId,
            );
        }

        Storage::disk('local')->delete($payloadPath);
    }
}
