<?php

namespace App\Services\Marketplace;

use App\Models\Order;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class ShippingLabelService
{
    public const SUPPORTED_PAPER_SIZES = ['80mm', '100x150', '100x100', '58mm', 'a4'];

    public function __construct(
        private readonly ShopeeConnector $shopeeConnector,
        private readonly TikTokShopConnector $tiktokConnector,
    ) {}

    /**
     * Get the local storage path for an order's shipping label PDF,
     * downloading it from the marketplace API if not already cached.
     *
     * Never mutates status_gudang, warehouse_handover_status, or stock_physical.
     */
    public function ensureLabelPdf(Order $order): string
    {
        if (
            $order->label_locked
            || $order->status_pesanan === 'dibatalkan'
            || in_array(strtoupper((string) $order->marketplace_status), ['CANCELLED', 'IN_CANCEL'], true)
        ) {
            throw new RuntimeException("Order {$order->no_pesanan} dibatalkan di marketplace — label dikunci.");
        }

        $order->loadMissing('store');
        $disk = Storage::disk('local');
        $path = $this->storagePath($order);

        if ($disk->exists($path)) {
            return $path;
        }

        $store = $order->store;
        if (! $store || $store->sync_mode !== 'api_active') {
            throw new RuntimeException('Toko tidak dalam mode API aktif.');
        }

        $channel = $store->api_channel ?: $store->platform;
        $pdfBytes = match ($channel) {
            'shopee' => $this->downloadShopeeLabel($order),
            'tiktok' => $this->downloadTikTokLabel($order),
            default => throw new RuntimeException("Channel API tidak didukung untuk unduh label: {$channel}"),
        };

        if ($pdfBytes === '') {
            throw new RuntimeException("File label PDF kosong untuk order {$order->no_pesanan}.");
        }

        $disk->put($path, $pdfBytes);

        return $path;
    }

    /**
     * Build a temporary ZIP archive containing cached/downloaded label PDFs for batch printing.
     *
     * @param  Collection<int, Order>  $orders
     * @return array{zip_path: string, count: int, printed_order_ids: array<int, int>, paper_size: string, thermal_mode: bool, errors: array<string, string>}
     */
    public function createBatchLabelZip(
        Collection $orders,
        string $paperSize = '100x150',
        bool $thermalMode = false
    ): array {
        $normalizedPaperSize = in_array($paperSize, self::SUPPORTED_PAPER_SIZES, true)
            ? $paperSize
            : '100x150';

        $disk = Storage::disk('local');
        $tempDir = storage_path('app/temp');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $zipPath = $tempDir . DIRECTORY_SEPARATOR . 'labels-' . now()->format('Ymd-His') . '-' . uniqid() . '.zip';
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip ZIP label pengiriman.');
        }

        $count = 0;
        $printedOrderIds = [];
        $errors = [];

        foreach ($orders as $order) {
            try {
                $relativePath = $this->ensureLabelPdf($order);
                $fullPath = $disk->path($relativePath);
                $entryName = preg_replace('/[^A-Za-z0-9\-_]/', '_', $order->no_pesanan) . '.pdf';
                $zip->addFile($fullPath, $entryName);
                $printedOrderIds[] = (int) $order->id;
                $count++;
            } catch (\Throwable $e) {
                $errors[$order->no_pesanan] = $e->getMessage();
            }
        }

        $zip->close();

        return [
            'zip_path' => $zipPath,
            'count' => $count,
            'printed_order_ids' => $printedOrderIds,
            'paper_size' => $normalizedPaperSize,
            'thermal_mode' => $thermalMode,
            'errors' => $errors,
        ];
    }

    /**
     * Delete cached shipping label PDFs older than the configured retention days.
     */
    public function cleanupExpiredLabels(?int $retentionDays = null): int
    {
        $days = $retentionDays ?? (int) config('marketplace.label_retention_days', 14);
        $cutoff = now()->subDays(max(1, $days))->timestamp;
        $disk = Storage::disk('local');

        $deleted = 0;
        foreach ($disk->allFiles('marketplace-labels') as $file) {
            if ($disk->lastModified($file) < $cutoff) {
                $disk->delete($file);
                $deleted++;
            }
        }

        return $deleted;
    }

    public function storagePath(Order $order): string
    {
        $safeOrderNo = preg_replace('/[^A-Za-z0-9\-_]/', '_', $order->no_pesanan);

        return "marketplace-labels/{$order->store_id}/{$safeOrderNo}.pdf";
    }

    private function downloadShopeeLabel(Order $order): string
    {
        $response = $this->shopeeConnector->downloadShippingDocument($order->store, [
            ['order_sn' => $order->no_pesanan],
        ]);

        if (! $response->successful()) {
            throw new RuntimeException("Shopee gagal mengunduh label ({$response->status()}).");
        }

        return $response->body();
    }

    private function downloadTikTokLabel(Order $order): string
    {
        $packageId = $order->shipping_label_ref ?: $order->no_pesanan;
        $result = $this->tiktokConnector->downloadShippingDocument($order->store, $packageId);
        $docUrl = $result['data']['doc_url'] ?? null;

        if (! is_string($docUrl) || $docUrl === '') {
            throw new RuntimeException('TikTok Shop tidak mengembalikan doc_url label.');
        }

        $response = Http::timeout((int) config('marketplace.tiktok.timeout', 15))->get($docUrl);
        if (! $response->successful()) {
            throw new RuntimeException("Gagal mengunduh PDF label TikTok ({$response->status()}).");
        }

        return $response->body();
    }
}
