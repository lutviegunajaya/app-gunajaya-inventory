<?php

namespace App\Services;

use App\Models\Courier;
use App\Models\HandoverLog;
use App\Models\Order;
use App\Models\OrderStatusLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class HandoverService
{
    public function __construct(
        private readonly StockService $stockService,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * Validasi nomor pesanan atau resi (termasuk 4 digit terakhir resi) untuk daftar scan serah terima.
     *
     * @return array{
     *   status: 'ready'|'not_packed'|'wrong_courier'|'already_handed_over'|'no_tracking'|'cancelled'|'not_found',
     *   message: string,
     *   order: array<string, mixed>|null
     * }
     */
    public function validateScan(string $query, ?int $courierId, ?string $session = null): array
    {
        $trimmed = trim($query);
        if ($trimmed === '') {
            return [
                'status' => 'not_found',
                'message' => 'Nomor pesanan atau resi kosong.',
                'order' => null,
            ];
        }

        $order = Order::query()
            ->with(['store:id,name', 'courier:id,official_name'])
            ->where(function ($q) use ($trimmed) {
                $q->where('no_pesanan', $trimmed)
                    ->orWhere('no_resi', $trimmed);

                if (mb_strlen($trimmed) >= 4) {
                    $q->orWhere('no_resi', 'like', '%' . $trimmed);
                }
            })
            ->first();

        if (! $order) {
            return [
                'status' => 'not_found',
                'message' => "Nomor pesanan atau resi \"{$trimmed}\" tidak ditemukan.",
                'order' => null,
            ];
        }

        $activeCourierName = $courierId
            ? (Courier::query()->whereKey($courierId)->value('official_name') ?? 'sesi aktif')
            : 'sesi aktif';

        $status = 'ready';
        $message = 'Siap diserahkan';

        if ($order->status_gudang === 'diterima_kurir') {
            $status = 'already_handed_over';
            $message = 'Sudah diserahkan';
        } elseif ($order->status_pesanan === 'dibatalkan') {
            $status = 'cancelled';
            $message = 'Pesanan dibatalkan';
        } elseif (empty($order->no_resi)) {
            $status = 'no_tracking';
            $message = 'Tanpa nomor resi';
        } elseif ($order->status_gudang !== 'proses_packing') {
            $status = 'not_packed';
            $message = 'Belum selesai packing';
        } elseif ($courierId !== null && (int) $order->courier_id !== $courierId) {
            $status = 'wrong_courier';
            $message = "Kurir bukan {$activeCourierName} (sesi aktif)";
        }

        return [
            'status' => $status,
            'message' => $message,
            'order' => [
                'id' => $order->id,
                'order_no' => $order->no_pesanan,
                'store_name' => $order->store?->name ?? '-',
                'courier_id' => $order->courier_id,
                'courier_name' => $order->courier?->official_name ?? '-',
                'tracking_no' => $order->no_resi,
                'warehouse_status' => $order->status_gudang,
                'marketplace_status' => $order->status_pesanan,
                'pickup_session' => $order->pickup_session,
                'packed_at' => $order->updated_at?->setTimezone('Asia/Jakarta')->format('H.i'),
            ],
        ];
    }

    /**
     * Proses serah terima kurir secara massal:
     * - Kunci baris order dengan lockForUpdate()
     * - Potong stok fisik & kurangi stok dipesan
     * - Ubah status gudang -> diterima_kurir & marketplace -> sedang_dikirim
     * - Catat ke order_status_logs, handover_logs, dan audit_logs
     *
     * @param  array<int, int>  $orderIds
     * @return array{count: int, handover_ids: array<int, int>}
     */
    public function processBulkHandover(
        array $orderIds,
        int $courierId,
        string $pickupSession,
        string $method,
        ?string $manualReason,
        int $userId,
        ?string $ipAddress = null,
    ): array {
        $uniqueIds = array_values(array_unique(array_map('intval', $orderIds)));
        sort($uniqueIds);

        if (empty($uniqueIds)) {
            throw new InvalidArgumentException('Pilih minimal 1 pesanan untuk diserahkan ke kurir.');
        }

        if ($method === 'manual_force' && blank($manualReason)) {
            throw new InvalidArgumentException('Alasan wajib diisi untuk penandaan manual.');
        }

        return DB::transaction(function () use (
            $uniqueIds,
            $courierId,
            $pickupSession,
            $method,
            $manualReason,
            $userId,
            $ipAddress
        ) {
            $orders = Order::query()
                ->with('items')
                ->whereIn('id', $uniqueIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($orders->count() !== count($uniqueIds)) {
                throw new InvalidArgumentException('Sebagian pesanan tidak ditemukan.');
            }

            $todayWib = Carbon::now('Asia/Jakarta')->toDateString();
            $handoverIds = [];

            foreach ($orders as $order) {
                if ($order->status_gudang === 'diterima_kurir') {
                    throw new InvalidArgumentException("Pesanan {$order->no_pesanan} sudah diserahkan ke kurir.");
                }
                if ($order->status_pesanan === 'dibatalkan') {
                    throw new InvalidArgumentException("Pesanan {$order->no_pesanan} sudah dibatalkan.");
                }
                if (empty($order->no_resi)) {
                    throw new InvalidArgumentException("Pesanan {$order->no_pesanan} belum memiliki nomor resi.");
                }
                if ($order->status_gudang !== 'proses_packing') {
                    throw new InvalidArgumentException("Pesanan {$order->no_pesanan} belum selesai packing.");
                }
                if ((int) $order->courier_id !== $courierId) {
                    throw new InvalidArgumentException("Pesanan {$order->no_pesanan} bukan milik kurir pada sesi aktif.");
                }

                $items = $order->items->map(fn ($item) => [
                    'product_id' => $item->product_id,
                    'qty' => $item->qty,
                ])->all();

                $this->stockService->deductPhysicalStock(
                    $items,
                    'handover',
                    $order->id,
                    $userId,
                    "Serah terima kurir ({$order->no_pesanan})"
                );

                $oldWarehouse = $order->status_gudang;
                $oldMarketplace = $order->status_pesanan;

                $order->status_gudang = 'diterima_kurir';
                if ($order->status_pesanan === 'sedang_diproses') {
                    $order->status_pesanan = 'sedang_dikirim';
                }
                $order->pickup_session = $pickupSession;
                $order->save();

                OrderStatusLog::create([
                    'order_id' => $order->id,
                    'track' => 'warehouse',
                    'old_status' => $oldWarehouse,
                    'new_status' => 'diterima_kurir',
                    'user_id' => $userId,
                    'reason' => "Serah terima kurir ({$method})",
                    'created_at' => now(),
                ]);

                if ($oldMarketplace !== $order->status_pesanan) {
                    OrderStatusLog::create([
                        'order_id' => $order->id,
                        'track' => 'marketplace',
                        'old_status' => $oldMarketplace,
                        'new_status' => $order->status_pesanan,
                        'user_id' => $userId,
                        'reason' => 'Otomatis saat serah terima kurir',
                        'created_at' => now(),
                    ]);
                }

                $handover = HandoverLog::create([
                    'order_id' => $order->id,
                    'courier_id' => $courierId,
                    'pickup_session' => $pickupSession,
                    'handover_date' => $todayWib,
                    'method' => $method,
                    'manual_reason' => $manualReason,
                    'user_id' => $userId,
                ]);

                $handoverIds[] = $handover->id;
            }

            $this->auditLogService->log(
                userId: $userId,
                action: 'bulk_handover',
                tableName: 'handover_logs',
                recordId: $handoverIds[0] ?? null,
                oldValues: null,
                newValues: [
                    'order_ids' => $uniqueIds,
                    'courier_id' => $courierId,
                    'pickup_session' => $pickupSession,
                    'method' => $method,
                    'count' => count($handoverIds),
                ],
                reason: $manualReason ?? 'Serah terima kurir',
            );

            return [
                'count' => count($handoverIds),
                'handover_ids' => $handoverIds,
            ];
        });
    }

    /**
     * Pembatalan serah terima oleh Admin:
     * - Mengembalikan stok fisik & stok dipesan
     * - Mengembalikan status gudang -> proses_packing & marketplace -> sedang_diproses
     * - Menolak jika pesanan sudah pesanan_selesai atau retur
     */
    public function cancelHandover(
        int $handoverLogId,
        string $reason,
        int $adminId,
        ?string $ipAddress = null,
    ): HandoverLog {
        if (blank($reason)) {
            throw new InvalidArgumentException('Alasan pembatalan wajib diisi.');
        }

        return DB::transaction(function () use ($handoverLogId, $reason, $adminId, $ipAddress) {
            /** @var HandoverLog|null $handover */
            $handover = HandoverLog::query()
                ->whereKey($handoverLogId)
                ->lockForUpdate()
                ->first();

            if (! $handover) {
                throw new InvalidArgumentException('Data serah terima tidak ditemukan.');
            }

            if ($handover->cancelled_at !== null) {
                throw new InvalidArgumentException('Serah terima ini sudah pernah dibatalkan.');
            }

            /** @var Order|null $order */
            $order = Order::query()
                ->with('items')
                ->whereKey($handover->order_id)
                ->lockForUpdate()
                ->first();

            if (! $order) {
                throw new InvalidArgumentException('Pesanan terkait tidak ditemukan.');
            }

            if (in_array($order->status_pesanan, ['pesanan_selesai', 'retur'], true)) {
                throw new InvalidArgumentException(
                    'Tidak bisa dibatalkan karena pesanan sudah Pesanan Selesai atau Retur. Gunakan Koreksi Order.'
                );
            }

            $items = $order->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'qty' => $item->qty,
            ])->all();

            $this->stockService->restoreHandoverStock(
                $items,
                'handover_cancel',
                $handover->id,
                $adminId,
                "Batalkan serah terima ({$order->no_pesanan}): {$reason}"
            );

            $oldValues = [
                'warehouse_status' => $order->status_gudang,
                'marketplace_status' => $order->status_pesanan,
                'cancelled_at' => $handover->cancelled_at,
            ];

            $order->status_gudang = 'proses_packing';
            if ($order->status_pesanan === 'sedang_dikirim') {
                $order->status_pesanan = 'sedang_diproses';
            }
            $order->save();

            OrderStatusLog::create([
                'order_id' => $order->id,
                'track' => 'warehouse',
                'old_status' => 'diterima_kurir',
                'new_status' => 'proses_packing',
                'user_id' => $adminId,
                'reason' => "Batalkan serah terima: {$reason}",
                'created_at' => now(),
            ]);

            OrderStatusLog::create([
                'order_id' => $order->id,
                'track' => 'marketplace',
                'old_status' => $oldValues['marketplace_status'],
                'new_status' => $order->status_pesanan,
                'user_id' => $adminId,
                'reason' => "Batalkan serah terima: {$reason}",
                'created_at' => now(),
            ]);

            $handover->cancelled_by = $adminId;
            $handover->cancelled_at = now();
            $handover->cancel_reason = $reason;
            $handover->save();

            $this->auditLogService->log(
                userId: $adminId,
                action: 'cancel_handover',
                tableName: 'handover_logs',
                recordId: $handover->id,
                oldValues: $oldValues,
                newValues: [
                    'warehouse_status' => $order->status_gudang,
                    'marketplace_status' => $order->status_pesanan,
                    'cancelled_at' => $handover->cancelled_at->toIso8601String(),
                    'cancel_reason' => $reason,
                ],
                reason: $reason,
            );

            return $handover->fresh(['order', 'courier', 'user', 'canceller']);
        });
    }
}
