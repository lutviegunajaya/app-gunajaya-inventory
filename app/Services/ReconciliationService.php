<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Reconciliation;
use App\Models\ReconciliationItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReconciliationService
{
    public const TOLERANCE_RP = 500;

    public function __construct(
        private SpreadsheetService $spreadsheetService,
        private AuditLogService $auditLogService,
    ) {}

    /**
     * Parse uploaded CSV/XLSX and reconcile against orders in the database.
     *
     * @return array{
     *   platform: string,
     *   filename: string,
     *   summary: array<string, int>,
     *   items: array<int, array<string, mixed>>
     * }
     */
    public function processUpload(string $filePath, string $extension, string $originalFilename, string $platform): array
    {
        $parsed = $this->spreadsheetService->parseFile($filePath, $extension, 5000);
        $rows = $parsed['rows'] ?? [];

        $normalizedRows = [];
        foreach ($rows as $row) {
            $orderNo = $this->extractOrderNo($row);
            if ($orderNo === '') {
                continue;
            }
            $reportedPayout = $this->extractReportedPayout($row);
            $storeLabel = $this->extractStoreLabel($row);

            $normalizedRows[] = [
                'order_no' => $orderNo,
                'reported_payout' => $reportedPayout,
                'store_label' => $storeLabel,
            ];
        }

        $orderNos = array_values(array_unique(array_column($normalizedRows, 'order_no')));
        $orders = Order::with(['store'])
            ->whereIn('no_pesanan', $orderNos)
            ->get()
            ->keyBy('no_pesanan');

        $platformLabel = $platform === 'tiktok_shop' ? 'TikTok Shop' : 'Shopee';

        $items = [];
        $matchedCount = 0;
        $mismatchCount = 0;
        $heldReturnCount = 0;
        $missingInAppCount = 0;
        $totalSales = 0;
        $totalEstimated = 0;
        $totalReported = 0;

        foreach ($normalizedRows as $row) {
            $orderNo = $row['order_no'];
            $reportedPayout = $row['reported_payout'];
            $order = $orders->get($orderNo);

            if (! $order) {
                $missingInAppCount++;
                $diff = $reportedPayout;
                $totalReported += $reportedPayout;

                $items[] = [
                    'order_id' => null,
                    'order_no' => $orderNo,
                    'store_label' => $row['store_label'] !== '' ? $row['store_label'] : "{$platformLabel} (menurut laporan)",
                    'total_sales' => null,
                    'estimated_payout' => null,
                    'reported_payout' => $reportedPayout,
                    'diff' => $diff,
                    'status' => 'tidak_ada_di_aplikasi',
                ];

                continue;
            }

            $feePct = (float) ($order->platform_fee_pct_snapshot ?? 22.5);
            $orderTotalJual = (int) round((float) $order->total_jual);
            $estimatedPayout = $order->platform_fee_amount > 0
                ? (int) round($orderTotalJual - $order->platform_fee_amount)
                : (int) round($orderTotalJual * (1 - ($feePct / 100)));

            $diff = $reportedPayout - $estimatedPayout;

            $isHeldReturn = $order->status_pesanan === 'retur';

            if ($isHeldReturn) {
                $status = 'ditahan_retur';
                $heldReturnCount++;
            } elseif (abs($diff) <= self::TOLERANCE_RP) {
                $status = 'cocok';
                $matchedCount++;
            } else {
                $status = 'selisih';
                $mismatchCount++;
            }

            $totalSales += $orderTotalJual;
            $totalEstimated += $estimatedPayout;
            $totalReported += $reportedPayout;

            $storeName = $order->store?->name ?? '-';
            $orderPlatform = $order->store?->platform === 'tiktok_shop' ? 'TikTok Shop' : ($order->store?->platform === 'shopee' ? 'Shopee' : $platformLabel);

            $items[] = [
                'order_id' => $order->id,
                'order_no' => $orderNo,
                'store_label' => "{$storeName} · {$orderPlatform}",
                'total_sales' => $orderTotalJual,
                'estimated_payout' => $estimatedPayout,
                'reported_payout' => $reportedPayout,
                'diff' => $diff,
                'status' => $status,
            ];
        }

        $totalDiff = $totalReported - $totalEstimated;

        return [
            'platform' => $platform,
            'filename' => $originalFilename,
            'summary' => [
                'total_rows' => count($items),
                'matched_count' => $matchedCount,
                'mismatch_count' => $mismatchCount,
                'held_return_count' => $heldReturnCount,
                'missing_in_app_count' => $missingInAppCount,
                'total_sales' => $totalSales,
                'total_estimated_payout' => $totalEstimated,
                'total_reported_payout' => $totalReported,
                'total_diff' => $totalDiff,
            ],
            'items' => $items,
        ];
    }

    /**
     * Record escrow settlement data on an order without mutating internal profit/snapshot columns.
     */
    public function recordOrderEscrow(
        Order $order,
        float $escrowPayoutActual,
        ?float $escrowGross = null,
        ?float $escrowFees = null
    ): Order {
        $estimatedPayout = self::calculateEstimatedPayout($order);
        $diff = round($escrowPayoutActual - $estimatedPayout, 2);

        $order->forceFill([
            'escrow_gross' => $escrowGross ?? $order->escrow_gross,
            'escrow_fees' => $escrowFees ?? $order->escrow_fees,
            'escrow_payout_actual' => round($escrowPayoutActual, 2),
            'escrow_diff_amount' => $diff,
            'escrow_reconciled_at' => now(),
        ])->save();

        return $order;
    }

    public static function calculateEstimatedPayout(Order $order): float
    {
        $feePct = (float) ($order->platform_fee_pct_snapshot ?? 22.5);
        $orderTotalJual = (float) $order->total_jual;

        return $order->platform_fee_amount > 0
            ? round($orderTotalJual - (float) $order->platform_fee_amount, 2)
            : round($orderTotalJual * (1 - ($feePct / 100)), 2);
    }

    /**
     * Save reconciliation session & items to database with audit log.
     */
    public function saveResult(User $user, array $payload): Reconciliation
    {
        $reconciliation = DB::transaction(function () use ($user, $payload) {
            $summary = $payload['summary'];

            $reconciliation = Reconciliation::create([
                'user_id' => $user->id,
                'platform' => $payload['platform'],
                'filename' => $payload['filename'],
                'total_rows' => $summary['total_rows'],
                'matched_count' => $summary['matched_count'],
                'mismatch_count' => $summary['mismatch_count'],
                'held_return_count' => $summary['held_return_count'],
                'missing_in_app_count' => $summary['missing_in_app_count'],
                'total_sales' => $summary['total_sales'],
                'total_estimated_payout' => $summary['total_estimated_payout'],
                'total_reported_payout' => $summary['total_reported_payout'],
                'total_diff' => $summary['total_diff'],
            ]);

            foreach ($payload['items'] as $item) {
                ReconciliationItem::create([
                    'reconciliation_id' => $reconciliation->id,
                    'order_id' => $item['order_id'] ?? null,
                    'order_no' => $item['order_no'],
                    'store_label' => $item['store_label'] ?? null,
                    'total_sales' => $item['total_sales'] ?? null,
                    'estimated_payout' => $item['estimated_payout'] ?? null,
                    'reported_payout' => $item['reported_payout'] ?? 0,
                    'diff' => $item['diff'] ?? 0,
                    'status' => $item['status'],
                ]);

                if (! empty($item['order_id'])) {
                    $order = Order::withoutGlobalScope('store')->find($item['order_id']);
                    if ($order) {
                        $this->recordOrderEscrow(
                            $order,
                            (float) ($item['reported_payout'] ?? 0),
                            isset($item['total_sales']) ? (float) $item['total_sales'] : null,
                            null
                        );
                    }
                }
            }

            $this->auditLogService->log(
                action: 'reconciliation_saved',
                tableName: 'reconciliations',
                recordId: $reconciliation->id,
                oldValues: null,
                newValues: [
                    'platform' => $reconciliation->platform,
                    'filename' => $reconciliation->filename,
                    'total_rows' => $reconciliation->total_rows,
                    'matched_count' => $reconciliation->matched_count,
                    'mismatch_count' => $reconciliation->mismatch_count,
                    'held_return_count' => $reconciliation->held_return_count,
                    'missing_in_app_count' => $reconciliation->missing_in_app_count,
                    'total_diff' => $reconciliation->total_diff,
                ],
                reason: "Simpan hasil rekonsiliasi {$reconciliation->filename}",
                userId: $user->id,
            );

            return $reconciliation;
        });

        app(CacheInvalidationService::class)->invalidateReconciliation();
        app(CacheInvalidationService::class)->invalidateOrders();

        return $reconciliation;
    }

    /**
     * Generate CSV content for mismatched / non-matched items.
     */
    public function exportMismatchCsv(array $items): string
    {
        $headers = ['No. Order', 'Toko', 'Total Jual', 'Estimasi Cair', 'Cair di Laporan', 'Selisih', 'Status'];
        $statusLabels = [
            'cocok' => 'Cocok',
            'selisih' => 'Selisih',
            'ditahan_retur' => 'Ditahan (Retur)',
            'tidak_ada_di_aplikasi' => 'Tidak ada di aplikasi',
        ];

        $rows = [];
        foreach ($items as $item) {
            if (($item['status'] ?? '') === 'cocok') {
                continue;
            }
            $rows[] = [
                $item['order_no'] ?? '',
                $item['store_label'] ?? '',
                $item['total_sales'] ?? '-',
                $item['estimated_payout'] ?? '-',
                $item['reported_payout'] ?? 0,
                $item['diff'] ?? 0,
                $statusLabels[$item['status'] ?? ''] ?? ($item['status'] ?? ''),
            ];
        }

        return $this->spreadsheetService->generateCsv($headers, $rows, ',');
    }

    private function extractOrderNo(array $row): string
    {
        $candidates = [
            'no_pesanan', 'no_order', 'order_no', 'order_id', 'order_sn',
            'no. pesanan', 'no. order', 'nomor pesanan', 'nomor_pesanan',
        ];
        foreach ($candidates as $key) {
            if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
                return trim((string) $row[$key]);
            }
        }
        return '';
    }

    private function extractReportedPayout(array $row): int
    {
        $candidates = [
            'cair_di_laporan', 'penghasilan_bersih', 'dana_cair', 'total_penghasilan',
            'settlement_amount', 'payout', 'net_payout', 'jumlah_cair', 'cair',
        ];
        foreach ($candidates as $key) {
            if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
                return $this->parseRupiah($row[$key]);
            }
        }
        return 0;
    }

    private function extractStoreLabel(array $row): string
    {
        $candidates = ['toko', 'store', 'nama_toko', 'shop_name'];
        foreach ($candidates as $key) {
            if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
                return trim((string) $row[$key]);
            }
        }
        return '';
    }

    private function parseRupiah(mixed $value): int
    {
        $str = trim((string) $value);
        $isNegative = str_starts_with($str, '-');
        $digits = preg_replace('/[^0-9]/', '', $str);
        if ($digits === '' || $digits === null) {
            return 0;
        }
        $num = (int) $digits;
        return $isNegative ? -$num : $num;
    }
}
