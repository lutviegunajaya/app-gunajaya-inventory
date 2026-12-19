<?php

namespace App\Jobs;

use App\Models\BulkImport;
use App\Models\Order;
use App\Models\User;
use App\Services\SalesService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessBulkStatusImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public int $bulkImportId,
        public int $storeId,
        public int $userId,
        public array $validRows
    ) {}

    public function handle(SalesService $salesService): void
    {
        $user = User::findOrFail($this->userId);
        $bulkImport = BulkImport::find($this->bulkImportId);
        $successCount = 0;

        foreach ($this->validRows as $row) {
            $order = Order::where('store_id', $this->storeId)
                ->where('no_pesanan', $row['no_pesanan'])
                ->first();

            if (! $order) {
                continue;
            }

            try {
                if ($row['target_status'] === 'retur') {
                    $defaultBearer = $order->store?->platform === 'shopee' ? 'marketplace' : 'seller';
                    $salesService->markReturn($order, [
                        'reason' => 'Diubah melalui impor CSV status massal',
                        'has_marketplace_tag' => true,
                        'shipping_bearer' => $defaultBearer,
                        'return_shipping_cost' => null,
                    ], $user);
                } else {
                    $salesService->updateOrderStatus(
                        $order,
                        $row['target_status'],
                        'Diubah melalui impor CSV status massal',
                        $user
                    );
                }
                $successCount++;
            } catch (\Throwable) {
                // Baris yang gagal saat eksekusi dilewati agar tidak memblokir baris lain
            }
        }

        if ($bulkImport) {
            $bulkImport->update([
                'success_count' => $successCount,
            ]);
        }
    }
}
