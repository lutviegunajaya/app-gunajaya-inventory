<?php

namespace App\Services;

use App\Jobs\ProcessBulkStatusImportJob;
use App\Models\BulkImport;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class BulkStatusService
{
    public function __construct(
        private SpreadsheetService $spreadsheetService
    ) {}

    public function preview(UploadedFile $file, int $storeId, User $user): array
    {
        $store = Store::findOrFail($storeId);
        if ($store->sync_mode === 'api_active' && $user->role !== 'admin') {
            app(AuditLogService::class)->log(
                'order.bulk_status_csv_rejected',
                'stores',
                $store->id,
                null,
                ['sync_mode' => $store->sync_mode],
                'Ditolak: preview ubah status CSV pada toko mode API Aktif (non-admin)',
                $user->id
            );
            throw ValidationException::withMessages([
                'store_id' => 'Toko ini menggunakan mode API Aktif. Ubah status massal CSV dinonaktifkan karena status mengikuti API.',
            ]);
        }
        $store = Store::findOrFail($storeId);
        if ($user->role !== 'admin') {
            $hasAccess = $user->userStores()->where('store_id', $storeId)->exists();
            if (! $hasAccess) {
                throw ValidationException::withMessages([
                    'store_id' => 'Anda tidak memiliki akses ke toko ini.',
                ]);
            }
        }

        $parsed = $this->spreadsheetService->parseFile(
            $file->getRealPath(),
            $file->getClientOriginalExtension(),
            2000
        );
        $rows = $parsed['rows'] ?? $parsed;
        if (count($rows) > 2000) {
            throw ValidationException::withMessages([
                'file' => 'Maksimal 2.000 baris per unggahan.',
            ]);
        }

        $orderNos = collect($rows)->pluck('no_pesanan')->filter()->unique()->values();
        $ordersByNo = Order::where('store_id', $storeId)
            ->whereIn('no_pesanan', $orderNos)
            ->get()
            ->keyBy('no_pesanan');

        $validRows = [];
        $failedRows = [];
        $previewRows = [];

        foreach (array_values($rows) as $index => $row) {
            $rowNumber = $index + 2;
            $noPesanan = trim((string) ($row['no_pesanan'] ?? ''));
            $rawStatus = trim((string) ($row['status'] ?? ''));
            $normalizedStatus = $this->normalizeStatus($rawStatus);

            $error = null;
            $note = null;

            if ($noPesanan === '') {
                $error = 'nomor pesanan kosong';
            } elseif (! $ordersByNo->has($noPesanan)) {
                $error = "nomor pesanan tidak ditemukan di {$store->name}";
            } else {
                /** @var Order $order */
                $order = $ordersByNo->get($noPesanan);

                if ($normalizedStatus === 'sedang_dikirim') {
                    $error = 'status ini terisi otomatis dari gudang';
                } elseif ($normalizedStatus === null) {
                    $error = "status '{$rawStatus}' tidak dikenali";
                } elseif ($order->status_pesanan === 'pesanan_selesai') {
                    $error = 'sudah Selesai dan terkunci';
                } elseif ($order->status_pesanan === 'dibatalkan' || ($order->label_locked ?? false)) {
                    $error = 'sudah dibatalkan atau terkunci (label_locked)';
                } elseif ($normalizedStatus === 'dibatalkan' && $order->status_gudang !== 'menunggu_packing') {
                    $error = 'sudah Proses Packing, hubungi admin';
                } elseif ($normalizedStatus === 'retur') {
                    $note = 'lengkapi alasan retur setelah impor';
                }
            }

            $item = [
                'row_number' => $rowNumber,
                'no_pesanan' => $noPesanan,
                'status_label' => $rawStatus,
                'target_status' => $normalizedStatus,
                'is_valid' => $error === null,
                'error' => $error,
                'note' => $note,
            ];

            $previewRows[] = $item;
            if ($error === null) {
                $validRows[] = $item;
            } else {
                $failedRows[] = $item;
            }
        }

        return [
            'store_id' => $store->id,
            'store_name' => $store->name,
            'filename' => $file->getClientOriginalName(),
            'total_rows' => count($rows),
            'valid_count' => count($validRows),
            'failed_count' => count($failedRows),
            'preview_rows' => $previewRows,
            'valid_rows' => $validRows,
            'failed_rows' => $failedRows,
        ];
    }

    public function confirm(array $payload, User $user): BulkImport
    {
        $store = Store::findOrFail((int) $payload['store_id']);
        if ($store->sync_mode === 'api_active' && $user->role !== 'admin') {
            app(AuditLogService::class)->log(
                'order.bulk_status_csv_rejected',
                'stores',
                $store->id,
                null,
                ['sync_mode' => $store->sync_mode],
                'Ditolak: konfirmasi ubah status CSV pada toko mode API Aktif (non-admin)',
                $user->id
            );
            throw ValidationException::withMessages([
                'store_id' => 'Toko ini menggunakan mode API Aktif. Ubah status massal CSV dinonaktifkan karena status mengikuti API.',
            ]);
        }
        if ($user->role !== 'admin') {
            $hasAccess = $user->userStores()->where('store_id', $store->id)->exists();
            if (! $hasAccess) {
                throw ValidationException::withMessages([
                    'store_id' => 'Anda tidak memiliki akses ke toko ini.',
                ]);
            }
        }
        $errorFilePath = null;
        $failedRows = $payload['failed_rows'] ?? [];

        if (count($failedRows) > 0) {
            $csvLines = ["baris,no_pesanan,status,alasan_gagal"];
            foreach ($failedRows as $fail) {
                $csvLines[] = implode(',', [
                    $fail['row_number'] ?? '',
                    '"'.str_replace('"', '""', (string) ($fail['no_pesanan'] ?? '')).'"',
                    '"'.str_replace('"', '""', (string) ($fail['status_label'] ?? '')).'"',
                    '"'.str_replace('"', '""', (string) ($fail['error'] ?? '')).'"',
                ]);
            }
            $errorFilePath = 'bulk-errors/status-'.now()->format('YmdHis').'-'.$user->id.'.csv';
            Storage::disk('local')->put($errorFilePath, implode("\n", $csvLines));
        }

        $bulkImport = BulkImport::create([
            'user_id' => $user->id,
            'store_id' => $payload['store_id'],
            'type' => 'bulk_status',
            'filename' => $payload['filename'],
            'total_rows' => $payload['total_rows'],
            'success_count' => count($payload['valid_rows'] ?? []),
            'failed_count' => count($failedRows),
            'error_file_path' => $errorFilePath,
        ]);

        ProcessBulkStatusImportJob::dispatch(
            $bulkImport->id,
            (int) $payload['store_id'],
            $user->id,
            $payload['valid_rows'] ?? []
        );

        return $bulkImport;
    }

    private function normalizeStatus(string $raw): ?string
    {
        $lower = mb_strtolower(trim($raw));

        return match ($lower) {
            'pesanan selesai', 'selesai', 'pesanan_selesai', 'completed' => 'pesanan_selesai',
            'sedang diproses', 'diproses', 'sedang_diproses', 'processing' => 'sedang_diproses',
            'retur', 'returned', 'return' => 'retur',
            'dibatalkan', 'batal', 'cancelled', 'canceled' => 'dibatalkan',
            'sedang dikirim', 'dikirim', 'sedang_dikirim', 'shipped' => 'sedang_dikirim',
            default => null,
        };
    }
}
