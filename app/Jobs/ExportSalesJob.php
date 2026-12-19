<?php

namespace App\Jobs;

use App\Models\DataTransfer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ExportSalesJob implements ShouldQueue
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
    ) {}

    public function handle(): void
    {
        $transfer = DataTransfer::query()->find($this->dataTransferId);
        if (! $transfer) {
            return;
        }

        $transfer->update(['status' => DataTransfer::STATUS_PROCESSING]);

        try {
            $user = User::query()->findOrFail($transfer->user_id);

            $query = Order::query()
                ->with(['store:id,name,platform', 'csUser:id,name'])
                ->when(! $user->isAdmin(), fn ($q) => $q->whereIn('store_id', $user->accessibleStoreIds()))
                ->when(! empty($this->filters['status']), fn ($q) => $q->where('status', $this->filters['status']))
                ->when(! empty($this->filters['store_id']), fn ($q) => $q->where('store_id', (int) $this->filters['store_id']))
                ->when(! empty($this->filters['date_from']), fn ($q) => $q->whereDate('created_at', '>=', $this->filters['date_from']))
                ->when(! empty($this->filters['date_to']), fn ($q) => $q->whereDate('created_at', '<=', $this->filters['date_to']))
                ->when(! empty($this->filters['search']), function ($q) {
                    $like = '%' . $this->filters['search'] . '%';
                    $q->where(function ($sub) use ($like) {
                        $sub->where('order_number', 'like', $like)
                            ->orWhere('tracking_number', 'like', $like)
                            ->orWhere('customer_name', 'like', $like);
                    });
                })
                ->orderBy('id');

            $totalRows = (clone $query)->count();
            $transfer->update(['total_rows' => $totalRows]);

            $filename = 'ekspor_penjualan_' . now('Asia/Jakarta')->format('Ymd_His') . '_' . $transfer->id . '.csv';
            $relativePath = 'exports/' . $filename;

            Storage::disk('local')->makeDirectory('exports');
            $fullPath = Storage::disk('local')->path($relativePath);

            $handle = fopen($fullPath, 'wb');
            if ($handle === false) {
                throw new \RuntimeException('Gagal membuka file ekspor untuk ditulis.');
            }

            // UTF-8 BOM for Excel compatibility
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'No Pesanan',
                'Toko',
                'Platform',
                'Status',
                'Nama Penerima',
                'Kurir',
                'No Resi',
                'Total Omzet',
                'CS',
                'Tanggal Dibuat',
            ]);

            $processed = 0;
            $query->chunk(500, function ($orders) use ($handle, &$processed, $transfer) {
                foreach ($orders as $order) {
                    fputcsv($handle, [
                        $order->order_number,
                        $order->store?->name ?? '-',
                        $order->store?->platform ?? '-',
                        $order->status,
                        $order->customer_name ?? '-',
                        $order->courier ?? '-',
                        $order->tracking_number ?? '-',
                        (float) $order->total_amount,
                        $order->csUser?->name ?? '-',
                        $order->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') ?? '-',
                    ]);
                    $processed++;
                }

                $transfer->update(['processed_rows' => $processed]);
            });

            fclose($handle);

            $transfer->update([
                'status' => DataTransfer::STATUS_COMPLETED,
                'file_path' => $relativePath,
                'processed_rows' => $processed,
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
