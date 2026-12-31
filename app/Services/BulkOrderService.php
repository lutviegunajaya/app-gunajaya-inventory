<?php

namespace App\Services;

use App\Models\BulkImport;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Support\Facades\Storage;

class BulkOrderService
{
    public function __construct(
        protected SpreadsheetService $spreadsheet,
        protected CourierService $courierService,
        protected PricingService $pricingService,
    ) {}

    public function normalizeHeaderKey(string $key): string
    {
        $normalized = mb_strtolower(trim($key));
        $normalized = preg_replace('/[\s.\-]+/', '_', $normalized) ?? $normalized;

        return trim($normalized, '_');
    }

    /**
     * @return array<string, list<string>>
     */
    protected function getImportHeaderAliases(): array
    {
        $configured = config('marketplace.import_header_aliases', []);
        if (is_array($configured) && $configured !== []) {
            return $configured;
        }

        return [
            'toko' => ['toko', 'nama_toko', 'shop_name', 'store'],
            'no_pesanan' => ['no_pesanan', 'nomor_pesanan', 'order_id', 'order_sn', 'no_order'],
            'sku' => ['sku', 'nomor_referensi_sku', 'sku_induk', 'seller_sku'],
            'qty' => ['qty', 'jumlah', 'quantity'],
            'harga_jual' => ['harga_jual', 'harga_setelah_diskon', 'total_harga_produk', 'sku_subtotal_after_discount', 'sku_unit_original_price', 'order_amount'],
            'nama_penerima' => ['nama_penerima', 'recipient', 'penerima'],
            'kurir' => ['kurir', 'opsi_pengiriman', 'shipping_provider_name', 'jasa_kirim'],
            'no_resi' => ['no_resi', 'tracking_id', 'tracking_number'],
            'catatan' => ['catatan', 'catatan_dari_pembeli', 'buyer_message'],
        ];
    }

    /**
     * Normalize Shopee Seller Centre / TikTok Seller Center / Internal export columns
     * into the internal bulk order row keys.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, string>
     */
    public function normalizeMarketplaceRow(array $row): array
    {
        $normalizedRow = [];
        foreach ($row as $k => $v) {
            $normKey = $this->normalizeHeaderKey((string) $k);
            if ($normKey !== '' && ! array_key_exists($normKey, $normalizedRow)) {
                $normalizedRow[$normKey] = trim((string) $v);
            }
        }

        $aliases = $this->getImportHeaderAliases();

        $pick = static function (array $keys) use ($normalizedRow): string {
            foreach ($keys as $key) {
                if (isset($normalizedRow[$key]) && $normalizedRow[$key] !== '') {
                    return $normalizedRow[$key];
                }
            }

            return '';
        };

        $hargaRaw = $pick($aliases['harga_jual'] ?? ['harga_jual']);

        if ($hargaRaw !== '' && ! is_numeric($hargaRaw)) {
            $cleaned = preg_replace('/[^0-9]/', '', $hargaRaw);
            if ($cleaned !== null && $cleaned !== '') {
                $hargaRaw = $cleaned;
            }
        }

        return [
            'toko' => $pick($aliases['toko'] ?? ['toko']),
            'no_pesanan' => $this->normalizeIdentifierValue($pick($aliases['no_pesanan'] ?? ['no_pesanan'])),
            'sku' => $pick($aliases['sku'] ?? ['sku']),
            'qty' => $pick($aliases['qty'] ?? ['qty']),
            'harga_jual' => $hargaRaw,
            'nama_penerima' => $pick($aliases['nama_penerima'] ?? ['nama_penerima']),
            'kurir' => $pick($aliases['kurir'] ?? ['kurir']),
            'no_resi' => $this->normalizeIdentifierValue($pick($aliases['no_resi'] ?? ['no_resi'])),
            'catatan' => $pick($aliases['catatan'] ?? ['catatan']),
        ];
    }

    /**
     * Normalize identifier fields (no_pesanan, no_resi) from Excel/CSV,
     * converting scientific notation (e.g. 2.41231E+13) back to plain digits.
     */
    protected function normalizeIdentifierValue(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }

        if (preg_match('/^\d+(?:\.\d+)?[eE][+-]?\d+$/', $trimmed) === 1) {
            $formatted = number_format((float) $trimmed, 0, '', '');
            if ($formatted !== '') {
                return $formatted;
            }
        }

        return $trimmed;
    }

    /**
     * Validate parsed CSV/XLSX rows for a single store with all-or-nothing per no_pesanan (PRD 5.2).
     *
     * @param  list<array<string, string>>  $rawRows
     * @return array{
     *     total_rows: int,
     *     valid_rows: int,
     *     failed_rows: int,
     *     valid_orders_count: int,
     *     failed_orders_count: int,
     *     rows: list<array<string, mixed>>,
     *     valid_orders: list<array<string, mixed>>,
     *     failed_export_rows: list<list<string|int|float|null>>
     * }
     */
    public function validateRows(Store $store, array $rawRows, bool $autoFillSuggestedPrice = false): array
    {
        $detectedHeaders = [];
        if (isset($rawRows[0]) && is_array($rawRows[0])) {
            $detectedHeaders = array_values(array_map(
                fn ($k) => $this->normalizeHeaderKey((string) $k),
                array_keys($rawRows[0])
            ));
        }

        $knownAliases = array_merge(...array_values($this->getImportHeaderAliases()));
        $unrecognizedHeaders = array_values(array_filter(
            $detectedHeaders,
            static fn (string $h) => $h !== '' && ! in_array($h, $knownAliases, true)
        ));

        $rawRows = array_map(fn (array $row) => $this->normalizeMarketplaceRow($row), $rawRows);

        $orderNumbers = [];
        $skus = [];
        $resiNumbers = [];

        foreach ($rawRows as $row) {
            $noPesanan = trim((string) ($row['no_pesanan'] ?? ''));
            $sku = trim((string) ($row['sku'] ?? ''));
            $noResi = trim((string) ($row['no_resi'] ?? ''));

            if ($noPesanan !== '') {
                $orderNumbers[] = $noPesanan;
            }
            if ($sku !== '') {
                $skus[] = mb_strtolower($sku);
            }
            if ($noResi !== '') {
                $resiNumbers[] = $noResi;
            }
        }

        $existingOrderNumbers = Order::withoutGlobalScope('store')
            ->where('store_id', $store->id)
            ->whereIn('no_pesanan', array_values(array_unique($orderNumbers)))
            ->pluck('no_pesanan')
            ->map(static fn ($v) => (string) $v)
            ->flip()
            ->all();

        $existingResiNumbers = [];
        if (count($resiNumbers) > 0) {
            $existingResiNumbers = Order::withoutGlobalScope('store')
                ->whereIn('no_resi', array_values(array_unique($resiNumbers)))
                ->pluck('no_resi')
                ->map(static fn ($v) => (string) $v)
                ->flip()
                ->all();
        }

        $productsBySku = Product::query()
            ->whereIn(\DB::raw('LOWER(sku)'), array_values(array_unique($skus)))
            ->get()
            ->keyBy(static fn (Product $p) => mb_strtolower($p->sku));

        $suggestedPriceCache = [];
        $courierCache = [];
        $evaluatedRows = [];
        $resiOwnerInFile = [];

        foreach ($rawRows as $index => $row) {
            $rowNumber = $index + 2; // 1-indexed + header row
            $tokoCol = trim((string) ($row['toko'] ?? ''));
            $noPesanan = trim((string) ($row['no_pesanan'] ?? ''));
            $sku = trim((string) ($row['sku'] ?? ''));
            $qtyRaw = trim((string) ($row['qty'] ?? ''));
            $hargaRaw = trim((string) ($row['harga_jual'] ?? ''));
            $namaPenerima = trim((string) ($row['nama_penerima'] ?? ''));
            $kurirRaw = trim((string) ($row['kurir'] ?? ''));
            $noResi = trim((string) ($row['no_resi'] ?? ''));
            $catatan = trim((string) ($row['catatan'] ?? ''));

            $error = null;
            $product = null;
            $courier = null;
            $qty = 0;
            $hargaJual = 0.0;

            if ($tokoCol !== '' && mb_strtolower($tokoCol) !== mb_strtolower($store->name)) {
                $error = "Kolom toko di file ({$tokoCol}) bukan {$store->name}";
            } elseif ($noPesanan === '') {
                $error = 'No. pesanan wajib diisi';
            } elseif (isset($existingOrderNumbers[$noPesanan])) {
                $error = 'No. pesanan sudah ada';
            } elseif ($sku === '') {
                $error = 'SKU wajib diisi';
            } else {
                $product = $productsBySku->get(mb_strtolower($sku));
                if (! $product) {
                    $error = "SKU {$sku} tidak ditemukan";
                } elseif (! $product->is_active) {
                    $error = "Produk {$product->sku} nonaktif";
                }
            }

            if ($error === null) {
                if (! preg_match('/^\d+$/', $qtyRaw) || (int) $qtyRaw <= 0) {
                    $error = 'Qty harus bilangan bulat lebih dari 0';
                } else {
                    $qty = (int) $qtyRaw;
                    $available = $product->stock_available;
                    if ($qty > $available) {
                        $error = "Qty melebihi stok ({$available})";
                    }
                }
            }

            if ($error === null) {
                if ($hargaRaw === '' && $autoFillSuggestedPrice) {
                    if (! isset($suggestedPriceCache[$product->id])) {
                        $calc = $this->pricingService->calculateSuggestedPrices((float) $product->hpp, $store->id);
                        $suggestedPriceCache[$product->id] = (float) $calc['suggested_price'];
                    }
                    $hargaJual = $suggestedPriceCache[$product->id];
                } elseif ($hargaRaw === '') {
                    $error = 'Harga jual wajib diisi';
                } elseif (preg_match('/[Rp\.\s]/i', $hargaRaw) || ! is_numeric($hargaRaw) || (float) $hargaRaw <= 0) {
                    $error = 'Harga jual harus angka > 0 tanpa titik atau simbol Rp';
                } else {
                    $hargaJual = round((float) $hargaRaw, 2);
                }
            }

            if ($error === null && $namaPenerima === '') {
                $error = 'Nama penerima wajib diisi';
            }

            if ($error === null) {
                if ($kurirRaw === '') {
                    $error = 'Kurir wajib diisi';
                } else {
                    $kurirKey = mb_strtolower($kurirRaw);
                    if (! array_key_exists($kurirKey, $courierCache)) {
                        $courierCache[$kurirKey] = $this->courierService->resolveCourierByName($kurirRaw);
                    }
                    $courier = $courierCache[$kurirKey];
                    if (! $courier) {
                        $error = "Kurir tidak dikenali ({$kurirRaw})";
                    }
                }
            }

            if ($error === null && $noResi !== '') {
                if (isset($existingResiNumbers[$noResi])) {
                    $error = "No. resi {$noResi} sudah ada";
                } elseif (isset($resiOwnerInFile[$noResi]) && $resiOwnerInFile[$noResi] !== $noPesanan) {
                    $error = "No. resi {$noResi} duplikat dengan pesanan lain di file";
                } else {
                    $resiOwnerInFile[$noResi] = $noPesanan;
                }
            }

            if ($error === null && mb_strlen($catatan) > 200) {
                $error = 'Catatan maksimal 200 karakter';
            }

            $evaluatedRows[] = [
                'row_number' => $rowNumber,
                'no_pesanan' => $noPesanan,
                'sku' => $sku,
                'qty' => $qty > 0 ? $qty : $qtyRaw,
                'harga_jual' => $hargaJual > 0 ? $hargaJual : $hargaRaw,
                'nama_penerima' => $namaPenerima,
                'kurir' => $kurirRaw,
                'no_resi' => $noResi,
                'catatan' => $catatan,
                'error' => $error,
                'product_id' => $product?->id,
                'courier_id' => $courier?->id,
                'qty_int' => $qty,
                'harga_float' => $hargaJual,
            ];
        }

        // Group by no_pesanan for order-level consistency & all-or-nothing check
        $groups = [];
        foreach ($evaluatedRows as $idx => $eval) {
            $key = $eval['no_pesanan'] !== '' ? $eval['no_pesanan'] : "__EMPTY_{$idx}";
            $groups[$key][] = $idx;
        }

        // Track cumulative stock across valid orders in this file
        $cumulativeStockUsed = [];
        $validOrders = [];
        $validOrdersCount = 0;
        $failedOrdersCount = 0;

        foreach ($groups as $orderKey => $indices) {
            $hasRowError = false;
            $firstPenerima = null;
            $firstCourierId = null;
            $firstResi = null;

            foreach ($indices as $idx) {
                $r = $evaluatedRows[$idx];
                if ($r['error'] !== null) {
                    $hasRowError = true;
                    continue;
                }

                if ($firstPenerima === null) {
                    $firstPenerima = mb_strtolower($r['nama_penerima']);
                    $firstCourierId = $r['courier_id'];
                    $firstResi = $r['no_resi'];
                } else {
                    if (mb_strtolower($r['nama_penerima']) !== $firstPenerima) {
                        $evaluatedRows[$idx]['error'] = 'Nama penerima berbeda dalam satu no_pesanan';
                        $hasRowError = true;
                    } elseif ($r['courier_id'] !== $firstCourierId) {
                        $evaluatedRows[$idx]['error'] = 'Kurir berbeda dalam satu no_pesanan';
                        $hasRowError = true;
                    } elseif ($r['no_resi'] !== '' && $firstResi !== '' && $r['no_resi'] !== $firstResi) {
                        $evaluatedRows[$idx]['error'] = 'No. resi berbeda dalam satu no_pesanan';
                        $hasRowError = true;
                    }
                }
            }

            // Check cumulative stock availability if all rows in this order look valid so far
            if (! $hasRowError) {
                $orderSkuQty = [];
                foreach ($indices as $idx) {
                    $pid = (int) $evaluatedRows[$idx]['product_id'];
                    $orderSkuQty[$pid] = ($orderSkuQty[$pid] ?? 0) + (int) $evaluatedRows[$idx]['qty_int'];
                }

                foreach ($orderSkuQty as $pid => $neededQty) {
                    /** @var Product|null $prod */
                    $prod = $productsBySku->first(static fn (Product $p) => $p->id === $pid);
                    $alreadyReservedInBatch = $cumulativeStockUsed[$pid] ?? 0;
                    $remaining = max(0, ($prod?->stock_available ?? 0) - $alreadyReservedInBatch);

                    if ($neededQty > $remaining) {
                        $hasRowError = true;
                        foreach ($indices as $idx) {
                            if ((int) $evaluatedRows[$idx]['product_id'] === $pid && $evaluatedRows[$idx]['error'] === null) {
                                $evaluatedRows[$idx]['error'] = "Qty melebihi stok tersisa ({$remaining})";
                            }
                        }
                    }
                }

                if (! $hasRowError) {
                    foreach ($orderSkuQty as $pid => $neededQty) {
                        $cumulativeStockUsed[$pid] = ($cumulativeStockUsed[$pid] ?? 0) + $neededQty;
                    }
                }
            }

            if ($hasRowError) {
                $failedOrdersCount++;
                foreach ($indices as $idx) {
                    if ($evaluatedRows[$idx]['error'] === null) {
                        $evaluatedRows[$idx]['error'] = "Order {$orderKey} dibatalkan karena baris lain di pesanan ini gagal";
                    }
                }
            } else {
                $validOrdersCount++;
                $first = $evaluatedRows[$indices[0]];
                $items = [];
                $catatan = null;
                $noResi = null;

                foreach ($indices as $idx) {
                    $r = $evaluatedRows[$idx];
                    $items[] = [
                        'product_id' => $r['product_id'],
                        'qty' => $r['qty_int'],
                        'harga_jual_per_pcs' => $r['harga_float'],
                    ];
                    if ($catatan === null && $r['catatan'] !== '') {
                        $catatan = $r['catatan'];
                    }
                    if ($noResi === null && $r['no_resi'] !== '') {
                        $noResi = $r['no_resi'];
                    }
                }

                $validOrders[] = [
                    'store_id' => $store->id,
                    'no_pesanan' => $first['no_pesanan'],
                    'nama_penerima' => $first['nama_penerima'],
                    'courier_id' => $first['courier_id'],
                    'no_resi' => $noResi,
                    'catatan' => $catatan,
                    'items' => $items,
                ];
            }
        }

        $validRows = 0;
        $failedRows = 0;
        $failedExportRows = [];

        foreach ($evaluatedRows as &$row) {
            $row['is_valid'] = $row['error'] === null;
            if ($row['is_valid']) {
                $validRows++;
            } else {
                $failedRows++;
                $failedExportRows[] = [
                    $row['no_pesanan'],
                    $row['sku'],
                    $row['qty'],
                    $row['harga_jual'],
                    $row['nama_penerima'],
                    $row['kurir'],
                    $row['no_resi'],
                    $row['catatan'],
                    $row['error'],
                ];
            }
        }
        unset($row);

        return [
            'total_rows' => count($evaluatedRows),
            'valid_rows' => $validRows,
            'failed_rows' => $failedRows,
            'valid_orders_count' => $validOrdersCount,
            'failed_orders_count' => $failedOrdersCount,
            'rows' => $evaluatedRows,
            'valid_orders' => $validOrders,
            'failed_export_rows' => $failedExportRows,
            'detected_headers' => $detectedHeaders,
            'unrecognized_headers' => $unrecognizedHeaders,
        ];
    }

    /**
     * Persist failed rows CSV if any, create BulkImport record, and store payload for queue job.
     *
     * @param  array<string, mixed>  $validationResult
     */
    public function createImportRecord(
        Store $store,
        int $userId,
        string $filename,
        array $validationResult,
        bool $adminOverride = false,
        ?string $overrideReason = null,
    ): BulkImport {
        $bulkImport = BulkImport::create([
            'user_id' => $userId,
            'store_id' => $store->id,
            'type' => 'bulk_order',
            'filename' => $filename,
            'total_rows' => $validationResult['total_rows'],
            'success_count' => 0,
            'failed_count' => $validationResult['failed_rows'],
            'error_file_path' => null,
        ]);

        if ($validationResult['failed_rows'] > 0) {
            $errorCsv = $this->spreadsheet->generateCsv(
                ['no_pesanan', 'sku', 'qty', 'harga_jual', 'nama_penerima', 'kurir', 'no_resi', 'catatan', 'alasan_gagal'],
                $validationResult['failed_export_rows']
            );
            $errorPath = "bulk-imports/errors_{$bulkImport->id}.csv";
            Storage::disk('local')->put($errorPath, $errorCsv);
            $bulkImport->update(['error_file_path' => $errorPath]);
        }

        $payloadPath = "bulk-imports/payload_{$bulkImport->id}.json";
        Storage::disk('local')->put($payloadPath, json_encode([
            'actor_id' => $userId,
            'admin_override' => $adminOverride,
            'override_reason' => $overrideReason,
            'valid_orders' => $validationResult['valid_orders'],
        ], JSON_THROW_ON_ERROR));

        return $bulkImport;
    }
}
