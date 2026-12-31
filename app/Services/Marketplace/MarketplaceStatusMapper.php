<?php

namespace App\Services\Marketplace;

use App\Services\AuditLogService;

class MarketplaceStatusMapper
{
    public const ARCHIVE_STATUSES = [
        'UNPAID',
        'CANCELLED',
        'IN_CANCEL',
    ];

    /**
     * Pemetaan terpusat status marketplace (Shopee, TikTok, dan status logistik/tracking)
     * ke status_pesanan internal pada tab payung Penjualan:
     * - sedang_diproses
     * - sedang_dikirim
     * - pesanan_selesai
     * - retur (+ rts_flag)
     * - dibatalkan / unpaid (arsip)
     */
    public const STATUS_MAP = [
        // Arsip / Unpaid
        'UNPAID' => 'unpaid',

        // Perlu Diproses (order masuk API sebelum atur pengiriman / proses gudang)
        'READY_TO_SHIP' => 'perlu_diproses',
        'RETRY_SHIP' => 'perlu_diproses',
        'AWAITING_SHIPMENT' => 'perlu_diproses',
        'AWAITING_COLLECTION' => 'perlu_diproses',
        'ON_HOLD' => 'perlu_diproses',
        'LOGISTICS_READY' => 'perlu_diproses',
        'LOGISTICS_REQUEST_CREATED' => 'perlu_diproses',

        // Sedang Diproses
        'PROCESSED' => 'sedang_diproses',
        'LOGISTICS_PICKUP_RETRY' => 'sedang_diproses',
        'LOGISTICS_PICKUP_FAILED' => 'sedang_diproses',

        // Sedang Dikirim
        'SHIPPED' => 'sedang_dikirim',
        'TO_CONFIRM_RECEIVE' => 'sedang_dikirim',
        'IN_TRANSIT' => 'sedang_dikirim',
        'PICKED_UP' => 'sedang_dikirim',
        'DELIVERED' => 'sedang_dikirim',
        'DELIVERY_FAILED' => 'sedang_dikirim',
        'LOGISTICS_PICKUP_DONE' => 'sedang_dikirim',
        'LOGISTICS_IN_TRANSIT' => 'sedang_dikirim',

        // Pesanan Selesai
        'COMPLETED' => 'pesanan_selesai',
        'LOGISTICS_DELIVERY_DONE' => 'pesanan_selesai',

        // Retur / Follow-up RTS
        'TO_RETURN' => 'retur',
        'RETURN' => 'retur',
        'RETURNED' => 'retur',
        'RTS' => 'retur',
        'RETURN_TO_SENDER' => 'retur',
        'FAILED_DELIVERY' => 'retur',
        'LOGISTICS_DELIVERY_FAILED' => 'retur',
        'LOGISTICS_COD_REJECTED' => 'retur',

        // Dibatalkan
        'CANCELLED' => 'dibatalkan',
        'IN_CANCEL' => 'dibatalkan',
        'LOGISTICS_REQUEST_CANCELLED' => 'dibatalkan',
    ];

    public function __construct(
        protected AuditLogService $auditLog,
    ) {}

    /**
     * Normalisasi string status marketplace.
     */
    public function normalize(?string $marketplaceStatus): ?string
    {
        if ($marketplaceStatus === null) {
            return null;
        }

        $normalized = strtoupper(trim($marketplaceStatus));

        return $normalized === '' ? null : $normalized;
    }

    /**
     * Apakah status termasuk status arsip awal (UNPAID / CANCELLED).
     */
    public function isArchiveStatus(?string $marketplaceStatus): bool
    {
        $normalized = $this->normalize($marketplaceStatus);

        return $normalized !== null && in_array($normalized, self::ARCHIVE_STATUSES, true);
    }

    /**
     * Apakah status termasuk pembatalan.
     */
    public function isCancellationStatus(?string $marketplaceStatus): bool
    {
        $normalized = $this->normalize($marketplaceStatus);

        return $normalized !== null && in_array($normalized, ['CANCELLED', 'IN_CANCEL', 'LOGISTICS_REQUEST_CANCELLED'], true);
    }

    /**
     * Petakan marketplace_status ke status_pesanan internal.
     * Jika status tidak dikenal, catat ke audit_logs dengan flag diagnostik dan kembalikan is_unknown = true
     * agar pemanggil dapat mempertahankan status aman tanpa error/kehilangan data.
     *
     * @return array{
     *     marketplace_status: ?string,
     *     status_pesanan: ?string,
     *     is_rts: bool,
     *     is_unknown: bool
     * }
     */
    public function map(
        ?string $marketplaceStatus,
        ?int $orderId = null,
        ?string $platform = null,
        ?int $actorId = null,
        bool $logUnknown = true,
    ): array {
        $normalized = $this->normalize($marketplaceStatus);

        if ($normalized === null) {
            return [
                'marketplace_status' => null,
                'status_pesanan' => null,
                'is_rts' => false,
                'is_unknown' => false,
            ];
        }

        if (array_key_exists($normalized, self::STATUS_MAP)) {
            $mapped = self::STATUS_MAP[$normalized];

            return [
                'marketplace_status' => $normalized,
                'status_pesanan' => $mapped,
                'is_rts' => $mapped === 'retur',
                'is_unknown' => false,
            ];
        }

        if ($logUnknown) {
            $this->auditLog->log(
                action: 'marketplace_status.unknown',
                tableName: 'orders',
                recordId: $orderId ?? 0,
                oldValues: [],
                newValues: [
                    'marketplace_status' => $normalized,
                    'platform' => $platform,
                    'unknown_status_flag' => true,
                ],
                reason: "Status marketplace tidak dikenal ({$normalized}); status pesanan dipertahankan aman.",
                userId: $actorId,
            );
        }

        return [
            'marketplace_status' => $normalized,
            'status_pesanan' => null,
            'is_rts' => false,
            'is_unknown' => true,
        ];
    }
}
