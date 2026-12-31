<?php

namespace App\Services\Marketplace;

use App\Models\Order;
use App\Models\Store;
use App\Services\AuditLogService;
use Carbon\CarbonInterface;

class OrderSyncGuard
{
    public function __construct(
        protected AuditLogService $auditLog,
    ) {}

    public function statusRank(?string $status): int
    {
        return match ($status) {
            'perlu_diproses' => 10,
            'sedang_diproses' => 20,
            'sedang_dikirim' => 30,
            'pesanan_selesai' => 40,
            default => 0,
        };
    }

    /**
     * Evaluasi apakah pembaruan dari webhook/polling/API harus diabaikan pada mode hybrid_fallback
     * untuk mencegah data lama/mundur menimpa status terminal atau edit manual terbaru.
     */
    public function shouldIgnoreSyncUpdate(
        Order $order,
        Store $store,
        ?string $incomingStatus,
        ?string $incomingResi,
        string $incomingSource,
        ?CarbonInterface $eventTime = null,
    ): bool {
        if ($store->sync_mode !== 'hybrid_fallback') {
            return false;
        }

        // Pembatalan / retur selalu diizinkan diproses secara idempoten.
        if (in_array($incomingStatus, ['dibatalkan', 'retur'], true)) {
            return false;
        }

        $currentStatus = $order->status_pesanan;
        $currentRank = $this->statusRank($currentStatus);
        $incomingRank = $this->statusRank($incomingStatus);

        // 1. Guard status terminal (pesanan_selesai)
        if ($currentStatus === 'pesanan_selesai') {
            $isDowngrade = $incomingStatus !== null && $incomingStatus !== 'pesanan_selesai';
            $isResiOverwrite = $incomingResi !== null && $incomingResi !== '' && $order->no_resi !== null && $order->no_resi !== '' && $order->no_resi !== $incomingResi;

            if ($isDowngrade || $isResiOverwrite) {
                $this->recordConflict($order, $incomingStatus, $incomingResi, $incomingSource, 'Status terminal pesanan_selesai tidak boleh ditimpa oleh event mundur/berbeda.');

                return true;
            }
        }

        // 2. Guard edit manual / manual_fallback_arrange / admin_override
        if (in_array($order->last_updated_source, ['manual_fallback_arrange', 'admin_override', 'manual_input'], true)) {
            if ($incomingStatus !== null && $incomingRank > 0 && $currentRank > 0 && $incomingRank < $currentRank) {
                $this->recordConflict($order, $incomingStatus, $incomingResi, $incomingSource, "Status mundur ({$incomingStatus}) diabaikan karena order sudah diperbarui oleh {$order->last_updated_source}.");

                return true;
            }

            if ($eventTime !== null && $order->last_source_updated_at !== null && $eventTime->lt($order->last_source_updated_at)) {
                if ($incomingStatus === null || $incomingRank <= $currentRank) {
                    $this->recordConflict($order, $incomingStatus, $incomingResi, $incomingSource, "Event {$incomingSource} lebih lama dari pembaruan {$order->last_updated_source} terakhir.");

                    return true;
                }
            }
        }

        return false;
    }

    private function recordConflict(
        Order $order,
        ?string $incomingStatus,
        ?string $incomingResi,
        string $incomingSource,
        string $reason,
    ): void {
        $this->auditLog->log(
            action: 'sync_conflict_ignored',
            tableName: 'orders',
            recordId: $order->id,
            oldValues: [
                'status_pesanan' => $order->status_pesanan,
                'no_resi' => $order->no_resi,
                'last_updated_source' => $order->last_updated_source,
                'last_source_updated_at' => $order->last_source_updated_at?->toIso8601String(),
            ],
            newValues: [
                'incoming_status' => $incomingStatus,
                'incoming_resi' => $incomingResi,
                'incoming_source' => $incomingSource,
            ],
            reason: $reason,
            userId: null,
        );
    }
}
