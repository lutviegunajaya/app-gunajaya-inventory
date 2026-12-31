<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\OrderStatusLog;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\Marketplace\MarketplaceStatusMapper;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderUpsertService
{
    public const DATA_SOURCES = [
        'api_webhook',
        'api_poll',
        'csv_import',
        'manual_input',
    ];

    public const ARCHIVE_MARKETPLACE_STATUSES = [
        'UNPAID',
        'CANCELLED',
    ];

    /**
     * Kolom yang dikunci dan TIDAK BOLEH ditimpa oleh API/Webhook maupun CSV ulang.
     */
    public const LOCKED_FIELDS = [
        'cs_id',
        'total_hpp',
        'platform_fee_pct_snapshot',
        'marketplace_fixed_fee_snapshot',
        'refund_fixed_fee_snapshot',
        'packing_fee_snapshot',
        'ad_benchmark_pct_snapshot',
        'return_benchmark_pct_snapshot',
        'target_margin_pct_snapshot',
        'is_reviewed_by_admin',
        'admin_review_notes',
        'status_gudang',
        'warehouse_status_changed_at',
        'pickup_session',
        'cs_warning_reason',
    ];

    /**
     * Kolom yang boleh diperbarui oleh API/Webhook saat upsert order yang sudah ada.
     */
    public const API_UPDATABLE_FIELDS = [
        'marketplace_status',
        'no_resi',
        'shipping_label_path',
        'ship_by_date',
        'rts_flag',
        'rts_detected_at',
        'rts_followup_status',
        'escrow_gross',
        'escrow_fees',
        'escrow_payout_actual',
        'escrow_diff_amount',
        'escrow_reconciled_at',
        'marketplace_status_changed_at',
    ];

    public function __construct(
        protected OrderService $orderService,
        protected StockService $stockService,
        protected PricingService $pricingService,
        protected ProfitCalculatorService $profitCalculator,
        protected AuditLogService $auditLog,
        protected MarketplaceStatusMapper $statusMapper,
    ) {}

    /**
     * Pastikan pembuatan order baru diizinkan sesuai sync_mode toko & peran aktor.
     */
    public function assertCanCreateOrder(
        Store $store,
        string $dataSource,
        ?User $actor = null,
        bool $adminOverride = false,
        ?string $overrideReason = null,
        bool $logAudit = true,
    ): void {
        if ($store->sync_mode !== 'api_active') {
            return;
        }

        if (! in_array($dataSource, ['csv_import', 'manual_input'], true)) {
            return;
        }

        if (! $adminOverride || $actor?->role !== 'admin') {
            throw ValidationException::withMessages([
                'sync_mode' => "Toko {$store->name} sedang dalam mode API Aktif. Input manual/CSV dikunci untuk mencegah duplikasi.",
            ]);
        }

        if (trim((string) $overrideReason) === '') {
            throw ValidationException::withMessages([
                'override_reason' => 'Alasan override wajib diisi saat Admin melakukan input manual/CSV pada toko mode API Aktif.',
            ]);
        }

        if ($logAudit) {
            $this->auditLog->log(
                action: 'dual_mode_override',
                tableName: 'stores',
                recordId: $store->id,
                oldValues: ['sync_mode' => $store->sync_mode],
                newValues: ['data_source' => $dataSource],
                reason: trim((string) $overrideReason),
                userId: $actor->id,
            );
        }
    }

    /**
     * Upsert order secara idempoten berdasarkan kunci komposit (store_id, no_pesanan).
     */
    public function upsertOrder(
        array $data,
        int $actorId,
        bool $adminOverride = false,
        ?string $overrideReason = null,
        bool $logOverrideAudit = true,
    ): Order {
        $storeId = (int) $data['store_id'];
        $noPesanan = trim((string) $data['no_pesanan']);
        $dataSource = (string) ($data['data_source'] ?? 'manual_input');
        $marketplaceStatus = $this->statusMapper->normalize($data['marketplace_status'] ?? null);

        return DB::transaction(function () use (
            $data,
            $storeId,
            $noPesanan,
            $dataSource,
            $marketplaceStatus,
            $actorId,
            $adminOverride,
            $overrideReason,
            $logOverrideAudit,
        ): Order {
            $store = Store::query()->findOrFail($storeId);
            $actor = User::query()->find($actorId);

            $existing = Order::withoutGlobalScope('store')
                ->where('store_id', $storeId)
                ->where('no_pesanan', $noPesanan)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (in_array($dataSource, ['csv_import', 'manual_input'], true)) {
                    return $existing->fresh(['items', 'store']);
                }

                return $this->updateExistingOrder($existing, $data, $marketplaceStatus, $actorId);
            }

            $this->assertCanCreateOrder($store, $dataSource, $actor, $adminOverride, $overrideReason, $logOverrideAudit);

            if ($this->statusMapper->isArchiveStatus($marketplaceStatus)) {
                return $this->createArchivedOrder($data, $storeId, $noPesanan, $dataSource, $marketplaceStatus, $actorId);
            }

            $order = $this->orderService->createOrder(
                array_merge($data, ['_skip_sync_mode_check' => true]),
                $actorId
            );

            $mapped = $this->statusMapper->map($marketplaceStatus, $order->id, $store->platform, $actorId);
            $fillData = [
                'data_source' => $dataSource,
                'marketplace_status' => $marketplaceStatus,
                'shipping_label_path' => $data['shipping_label_path'] ?? null,
                'ship_by_date' => $data['ship_by_date'] ?? null,
            ];

            if (! $mapped['is_unknown'] && $mapped['status_pesanan'] !== null) {
                // Untuk toko manual_only atau input manual/CSV, order baru tetap langsung masuk sedang_diproses
                $isApiModeOrder = in_array($store->sync_mode, ['api_active', 'hybrid_fallback'], true)
                    && in_array($dataSource, ['api_webhook', 'api_poll'], true);

                if ($mapped['status_pesanan'] === 'perlu_diproses' && ! $isApiModeOrder) {
                    $fillData['status_pesanan'] = 'sedang_diproses';
                } else {
                    $fillData['status_pesanan'] = $mapped['status_pesanan'];
                }

                if ($mapped['is_rts']) {
                    $now = now();
                    $fillData['rts_flag'] = true;
                    $fillData['rts_detected_at'] = $now;
                    $fillData['rts_followup_status'] = 'pending_followup';
                }
            }

            $order->forceFill($fillData)->save();

            return $order->fresh(['items', 'store']);
        });
    }

    protected function updateExistingOrder(Order $existing, array $data, ?string $marketplaceStatus, int $actorId): Order
    {
        $updates = Arr::only($data, self::API_UPDATABLE_FIELDS);

        // Pastikan kolom terkunci tidak pernah ikut tertimpa meskipun ada di payload
        foreach (self::LOCKED_FIELDS as $lockedField) {
            unset($updates[$lockedField]);
        }

        // Jangan menimpa no_resi yang sudah ada dengan nilai kosong, atau pada order yang dibatalkan / label_locked
        if (
            (array_key_exists('no_resi', $updates) && trim((string) $updates['no_resi']) === '')
            || ($existing->label_locked ?? false)
            || $existing->status_pesanan === 'dibatalkan'
        ) {
            unset($updates['no_resi'], $updates['shipping_label_path']);
        }

        if ($marketplaceStatus !== null) {
            $updates['marketplace_status'] = $marketplaceStatus;

            // Celah #3: Promosi order arsip UNPAID -> aktif (mis. READY_TO_SHIP) dengan reservasi stok atomik & idempoten
            if (
                $existing->status_gudang === 'archived'
                && $existing->status_pesanan === 'unpaid'
                && ! $this->statusMapper->isArchiveStatus($marketplaceStatus)
            ) {
                return $this->promoteArchivedOrderToActive($existing, $updates, $marketplaceStatus, $actorId);
            }

            // Celah #4: Penanganan CANCELLED yang aman sesuai status gudang/pesanan
            if ($this->statusMapper->isCancellationStatus($marketplaceStatus)) {
                return $this->handleWebhookCancellation($existing, $updates, $actorId);
            }

            $mapped = $this->statusMapper->map($marketplaceStatus, $existing->id, $existing->store?->platform, $actorId);
            if (! $mapped['is_unknown'] && $mapped['status_pesanan'] !== null) {
                if (! in_array($existing->status_pesanan, ['dibatalkan', 'retur'], true)) {
                    if ($mapped['status_pesanan'] !== $existing->status_pesanan) {
                        $updates['status_pesanan'] = $mapped['status_pesanan'];
                        $updates['marketplace_status_changed_at'] = now();
                    }

                    if ($mapped['is_rts']) {
                        $now = now();
                        $updates['rts_flag'] = true;
                        $updates['rts_detected_at'] = $existing->rts_detected_at ?? $now;
                        $updates['rts_followup_status'] = $existing->rts_followup_status ?? 'pending_followup';
                    }
                }
            }
        }

        if ($updates !== []) {
            $existing->forceFill($updates)->save();
        }

        return $existing->fresh(['items', 'store']);
    }

    /**
     * Promosikan order arsip UNPAID menjadi order aktif (menunggu_packing) & reservasi stok secara atomik.
     */
    protected function promoteArchivedOrderToActive(
        Order $existing,
        array $updates,
        string $marketplaceStatus,
        int $actorId,
    ): Order {
        $existing->loadMissing('items');

        $stockItems = $existing->items
            ->map(static fn (OrderItem $item) => [
                'product_id' => (int) $item->product_id,
                'qty' => (int) $item->qty,
            ])
            ->values()
            ->all();

        $this->stockService->reserveStock(
            items: $stockItems,
            referenceType: Order::class,
            referenceId: $existing->id,
            userId: $actorId,
            reason: "Aktivasi order arsip {$existing->no_pesanan} ({$marketplaceStatus})",
        );

        $fee = $this->pricingService->getActiveFeeSetting($existing->store_id);
        $feeSnapshot = $this->profitCalculator->buildFeeSnapshot($fee);
        $profit = $this->profitCalculator->calculate(
            totalJual: (float) $existing->total_jual,
            totalHpp: (float) $existing->total_hpp,
            platformFeePct: (float) $feeSnapshot['platform_fee_pct_snapshot'],
            marketplaceFixedFee: (float) $feeSnapshot['marketplace_fixed_fee_snapshot'],
            packingFee: (float) $feeSnapshot['packing_fee_snapshot'],
            adBenchmarkPct: (float) $feeSnapshot['ad_benchmark_pct_snapshot'],
            returnBenchmarkPct: (float) $feeSnapshot['return_benchmark_pct_snapshot'],
            targetMarginPct: (float) $feeSnapshot['target_margin_pct_snapshot'],
        );

        $now = now();

        $existing->forceFill(array_merge($updates, $feeSnapshot, [
            'status_gudang' => 'menunggu_packing',
            'status_pesanan' => 'sedang_diproses',
            'warehouse_status_changed_at' => $now,
            'marketplace_status_changed_at' => $now,
            'platform_fee_amount' => $profit['platform_fee_amount'],
            'net_profit' => $profit['net_profit'],
            'margin_pct' => $profit['margin_pct'],
            'warning_type' => $profit['warning_type'],
        ]))->save();

        OrderStatusLog::create([
            'order_id' => $existing->id,
            'track' => 'warehouse',
            'old_status' => 'archived',
            'new_status' => 'menunggu_packing',
            'user_id' => $actorId,
            'reason' => "Order dibayar ({$marketplaceStatus})",
            'created_at' => $now,
        ]);

        OrderStatusLog::create([
            'order_id' => $existing->id,
            'track' => 'marketplace',
            'old_status' => 'unpaid',
            'new_status' => 'sedang_diproses',
            'user_id' => $actorId,
            'reason' => "Order dibayar ({$marketplaceStatus})",
            'created_at' => $now,
        ]);

        $this->auditLog->log(
            action: 'order.promoted_from_archive',
            tableName: 'orders',
            recordId: $existing->id,
            oldValues: ['status_gudang' => 'archived', 'status_pesanan' => 'unpaid'],
            newValues: ['status_gudang' => 'menunggu_packing', 'status_pesanan' => 'sedang_diproses', 'marketplace_status' => $marketplaceStatus],
            reason: "Promosi otomatis dari arsip UNPAID ke {$marketplaceStatus}",
            userId: $actorId,
        );

        return $existing->fresh(['items', 'store']);
    }

    /**
     * Tangani pembatalan marketplace (webhook maupun polling/sync job) secara terpusat dan idempoten.
     */
    public function handleMarketplaceCancellation(
        Order $existing,
        array $updates = [],
        int $actorId = 0,
        string $source = 'api_webhook',
    ): Order {
        return DB::transaction(function () use ($existing, $updates, $actorId, $source) {
            $locked = Order::query()
                ->where('store_id', $existing->store_id)
                ->where('no_pesanan', $existing->no_pesanan)
                ->lockForUpdate()
                ->firstOrFail();

            return $this->handleWebhookCancellation($locked, $updates, $actorId, $source);
        });
    }

    /**
     * Tangani webhook CANCELLED sesuai status gudang:
     * - Sudah diterima_kurir / dikirim / selesai -> alur RTS/Retur tanpa auto-restock fisik.
     * - Masih menunggu_packing / proses_packing -> lepas stock_reserved & ubah ke dibatalkan.
     */
    protected function handleWebhookCancellation(Order $existing, array $updates, int $actorId, string $source = 'api_webhook'): Order
    {
        if (in_array($existing->status_pesanan, ['dibatalkan', 'retur'], true)) {
            if ($updates !== []) {
                $existing->forceFill($updates)->save();
            }

            return $existing->fresh(['items', 'store']);
        }

        $now = now();

        if (
            $existing->status_gudang === 'diterima_kurir'
            || in_array($existing->status_pesanan, ['sedang_dikirim', 'pesanan_selesai'], true)
        ) {
            $oldPesanan = $existing->status_pesanan;

            $existing->forceFill(array_merge($updates, [
                'marketplace_status' => 'CANCELLED',
                'status_pesanan' => 'retur',
                'marketplace_status_changed_at' => $now,
                'rts_flag' => true,
                'rts_detected_at' => $existing->rts_detected_at ?? $now,
                'rts_followup_status' => $existing->rts_followup_status ?? 'pending_followup',
            ]))->save();

            OrderReturn::firstOrCreate(
                ['order_id' => $existing->id],
                [
                    'reason' => 'Dibatalkan marketplace setelah pengiriman (RTS)',
                    'has_marketplace_tag' => true,
                    'shipping_bearer' => 'marketplace',
                    'return_shipping_cost' => null,
                    'is_shipping_cost_missing' => false,
                    'condition' => 'pending',
                    'hpp_loss' => 0,
                    'packing_loss' => 0,
                    'shipping_loss' => 0,
                ]
            );

            OrderStatusLog::create([
                'order_id' => $existing->id,
                'track' => 'marketplace',
                'old_status' => $oldPesanan,
                'new_status' => 'retur',
                'user_id' => $actorId,
                'reason' => 'Webhook CANCELLED setelah serah terima kurir (masuk alur RTS/Retur)',
                'created_at' => $now,
            ]);

            $this->auditLog->log(
                action: 'order.webhook_rts_detected',
                tableName: 'orders',
                recordId: $existing->id,
                oldValues: ['status_pesanan' => $oldPesanan, 'status_gudang' => $existing->status_gudang],
                newValues: ['status_pesanan' => 'retur', 'rts_flag' => true],
                reason: 'Webhook CANCELLED diterima setelah serah terima kurir; menunggu konfirmasi fisik Gudang.',
                userId: $actorId,
            );

            return $existing->fresh(['items', 'store']);
        }

        if (in_array($existing->status_gudang, ['menunggu_packing', 'proses_packing'], true)) {
            $existing->loadMissing('items');
            $stockItems = $existing->items
                ->map(static fn (OrderItem $item) => [
                    'product_id' => (int) $item->product_id,
                    'qty' => (int) $item->qty,
                ])
                ->values()
                ->all();

            $this->stockService->releaseStock(
                items: $stockItems,
                referenceType: Order::class,
                referenceId: $existing->id,
                userId: $actorId,
                reason: "Pembatalan webhook order {$existing->no_pesanan}",
            );

            $oldGudang = $existing->status_gudang;
            $oldPesanan = $existing->status_pesanan;

            $existing->forceFill(array_merge($updates, [
                'marketplace_status' => 'CANCELLED',
                'status_gudang' => 'archived',
                'status_pesanan' => 'dibatalkan',
                'warehouse_status_changed_at' => $now,
                'marketplace_status_changed_at' => $now,
            ]))->save();

            OrderStatusLog::create([
                'order_id' => $existing->id,
                'track' => 'warehouse',
                'old_status' => $oldGudang,
                'new_status' => 'archived',
                'user_id' => $actorId,
                'reason' => 'Dibatalkan oleh webhook marketplace',
                'created_at' => $now,
            ]);

            OrderStatusLog::create([
                'order_id' => $existing->id,
                'track' => 'marketplace',
                'old_status' => $oldPesanan,
                'new_status' => 'dibatalkan',
                'user_id' => $actorId,
                'reason' => 'Dibatalkan oleh webhook marketplace',
                'created_at' => $now,
            ]);

            $this->auditLog->log(
                action: 'order.webhook_cancelled',
                tableName: 'orders',
                recordId: $existing->id,
                oldValues: ['status_gudang' => $oldGudang, 'status_pesanan' => $oldPesanan],
                newValues: ['status_gudang' => 'archived', 'status_pesanan' => 'dibatalkan', 'label_locked' => true, 'source' => $source],
                reason: "Pembatalan marketplace ({$source}) sebelum serah terima kurir; stok reservasi dilepas dan label dikunci.",
                userId: $actorId,
            );

            return $existing->fresh(['items', 'store']);
        }

        // Fallback untuk order arsip (mis. unpaid -> cancelled)
        $existing->forceFill(array_merge($updates, [
            'marketplace_status' => 'CANCELLED',
            'status_pesanan' => 'dibatalkan',
            'marketplace_status_changed_at' => $now,
        ]))->save();

        return $existing->fresh(['items', 'store']);
    }

    /**
     * Simpan order UNPAID / CANCELLED sebagai arsip evaluasi tanpa memotong stok_tersedia maupun stok_fisik.
     */
    protected function createArchivedOrder(
        array $data,
        int $storeId,
        string $noPesanan,
        string $dataSource,
        string $marketplaceStatus,
        int $actorId,
    ): Order {
        $totalJual = 0.0;
        $totalHpp = 0.0;
        $itemsPayload = $data['items'] ?? [];

        $products = Product::query()
            ->whereIn('id', array_column($itemsPayload, 'product_id'))
            ->get()
            ->keyBy('id');

        foreach ($itemsPayload as $item) {
            $qty = (int) $item['qty'];
            $price = (float) $item['harga_jual_per_pcs'];
            $product = $products->get((int) $item['product_id']);
            $hpp = $product ? (float) $product->hpp : 0.0;

            $totalJual += $price * $qty;
            $totalHpp += $hpp * $qty;
        }

        $order = Order::create([
            'store_id' => $storeId,
            'cs_id' => $data['cs_id'] ?? $actorId,
            'courier_id' => $data['courier_id'] ?? null,
            'no_pesanan' => $noPesanan,
            'tanggal' => $data['tanggal'] ?? now('Asia/Jakarta')->toDateString(),
            'nama_penerima' => $data['nama_penerima'] ?? '-',
            'no_resi' => $data['no_resi'] ?? null,
            'shipping_label_path' => $data['shipping_label_path'] ?? null,
            'ship_by_date' => $data['ship_by_date'] ?? null,
            'catatan' => $data['catatan'] ?? null,
            'data_source' => $dataSource,
            'marketplace_status' => $marketplaceStatus,
            'status_gudang' => 'archived',
            'status_pesanan' => $this->statusMapper->isCancellationStatus($marketplaceStatus) ? 'dibatalkan' : 'unpaid',
            'total_jual' => $totalJual,
            'total_hpp' => $totalHpp,
        ]);

        foreach ($itemsPayload as $item) {
            $qty = (int) $item['qty'];
            $price = (float) $item['harga_jual_per_pcs'];
            $product = $products->get((int) $item['product_id']);
            $hpp = $product ? (float) $product->hpp : 0.0;

            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => (int) $item['product_id'],
                'qty' => $qty,
                'harga_jual_per_pcs' => $price,
                'hpp_snapshot' => $hpp,
                'subtotal' => $price * $qty,
            ]);
        }

        return $order->fresh(['items', 'store']);
    }
}
