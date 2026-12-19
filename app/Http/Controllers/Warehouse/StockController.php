<?php

namespace App\Http\Controllers\Warehouse;

use App\Exceptions\InsufficientStockException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Warehouse\MoveRackRequest;
use App\Http\Requests\Warehouse\StoreGoodsReceiptRequest;
use App\Http\Requests\Warehouse\StoreStockAdjustmentRequest;
use App\Http\Requests\Warehouse\StoreStockOpnameRequest;
use App\Models\HppHistory;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StockController extends Controller
{
    public function __construct(
        protected StockService $stockService,
    ) {}

    /**
     * Layar 11 — Gudang: Stok (Barang Masuk, Stock Opname, Penyesuaian, Pindah Rak, Kartu Stok).
     */
    public function index(Request $request): Response
    {
        $tab = (string) $request->input('tab', 'barang-masuk');
        $allowedTabs = ['barang-masuk', 'stock-opname', 'penyesuaian', 'pindah-rak', 'kartu-stok'];
        if (! in_array($tab, $allowedTabs, true)) {
            $tab = 'barang-masuk';
        }

        $search = trim((string) $request->input('search', ''));
        $rack = trim((string) $request->input('rack', ''));
        $movementType = trim((string) $request->input('movement_type', ''));
        $productId = $request->integer('product_id') ?: null;
        $dateFrom = trim((string) $request->input('date_from', '')) ?: now()->subDays(29)->toDateString();
        $dateTo = trim((string) $request->input('date_to', '')) ?: now()->toDateString();

        $products = Product::query()
            ->with('location:id,code,zone,rack,level')
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Product $p) => $this->serializeProduct($p));

        $opnameQuery = Product::query()
            ->with('location:id,code,zone,rack,level')
            ->where('is_active', true)
            ->orderBy('name');

        if ($rack !== '' && $rack !== 'all') {
            $opnameQuery->whereHas('location', function ($q) use ($rack) {
                $q->where('code', $rack)->orWhere('zone', $rack);
            });
        }

        $opnameProducts = $opnameQuery
            ->limit(100)
            ->get()
            ->map(fn (Product $p) => $this->serializeProduct($p));

        $movementsQuery = StockMovement::query()
            ->with(['product:id,sku,name', 'user:id,name'])
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo)
            ->orderByDesc('id');

        if ($search !== '') {
            $movementsQuery->where(function ($q) use ($search) {
                $q->where('reason', 'like', "%{$search}%")
                    ->orWhereHas('product', function ($pq) use ($search) {
                        $pq->where('name', 'like', "%{$search}%")
                            ->orWhere('sku', 'like', "%{$search}%")
                            ->orWhere('barcode', 'like', "%{$search}%");
                    });
            });
        }

        if ($movementType !== '' && $movementType !== 'all') {
            $movementsQuery->where('type', $movementType);
        }

        if ($productId) {
            $movementsQuery->where('product_id', $productId);
        }

        $movements = $movementsQuery
            ->paginate(50)
            ->withQueryString()
            ->through(fn (StockMovement $m) => $this->serializeMovement($m));

        $recentMovements = StockMovement::query()
            ->with(['product:id,sku,name', 'user:id,name'])
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->map(fn (StockMovement $m) => $this->serializeMovement($m));

        $locations = Location::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'zone', 'rack', 'level']);

        $pendingHppCount = HppHistory::query()
            ->where('status', 'pending')
            ->count();

        $recentOpnames = StockOpname::query()
            ->with(['product:id,sku,name', 'user:id,name'])
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->map(fn (StockOpname $o) => [
                'id' => $o->id,
                'opname_date' => $o->opname_date?->format('d M Y'),
                'sku' => $o->product?->sku,
                'product_name' => $o->product?->name,
                'system_qty' => $o->system_qty,
                'physical_qty' => $o->physical_qty,
                'diff_qty' => $o->diff_qty,
                'reason' => $o->reason,
                'user_name' => $o->user?->name ?? '-',
            ]);

        return Inertia::render('Warehouse/Stock/Index', [
            'activeTab' => $tab,
            'products' => $products,
            'opnameProducts' => $opnameProducts,
            'locations' => $locations,
            'movements' => $movements,
            'recentMovements' => $recentMovements,
            'recentOpnames' => $recentOpnames,
            'pendingHppCount' => $pendingHppCount,
            'suggestedNoteNo' => $this->generateNoteNo(),
            'todayWib' => now('Asia/Jakarta')->toDateString(),
            'filters' => [
                'search' => $search,
                'rack' => $rack,
                'movement_type' => $movementType,
                'product_id' => $productId,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
        ]);
    }

    /**
     * Layar 37 — Gudang: Barang Masuk (form detail multi-item).
     */
    public function goodsReceiptForm(): Response
    {
        $products = Product::query()
            ->with('location:id,code')
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Product $p) => $this->serializeProduct($p));

        $pendingHppCount = HppHistory::query()
            ->where('status', 'pending')
            ->count();

        return Inertia::render('Warehouse/Stock/GoodsReceipt', [
            'products' => $products,
            'pendingHppCount' => $pendingHppCount,
            'suggestedNoteNo' => $this->generateNoteNo(),
            'todayWib' => now('Asia/Jakarta')->toDateString(),
        ]);
    }

    /**
     * Store single or multi-item Barang Masuk (Layar 11 & Layar 37).
     */
    public function storeGoodsReceipt(StoreGoodsReceiptRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $result = $this->stockService->recordGoodsReceiptBatch(
                items: $validated['items'],
                referenceNote: trim((string) $validated['reference_note']),
                supplier: isset($validated['supplier']) && trim((string) $validated['supplier']) !== ''
                    ? trim((string) $validated['supplier'])
                    : null,
                receiptDate: (string) $validated['receipt_date'],
                userId: (int) $request->user()->id,
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['items' => $e->getMessage()])->withInput();
        }

        $productIds = collect($validated['items'])->pluck('product_id')->unique()->values()->all();
        $suggestionText = $result['suggestions_count'] > 0
            ? " {$result['suggestions_count']} saran HPP masuk antrean Admin."
            : '';

        return back()->with([
            'success' => "Barang masuk nota {$validated['reference_note']} tersimpan ({$result['movements_count']} baris, {$result['total_qty']} pcs).{$suggestionText}",
            'received_product_ids' => $productIds,
        ]);
    }

    /**
     * Layar 33 — Gudang: Penyesuaian Stok dan Pindah Rak (halaman detail).
     */
    public function adjustmentPage(Request $request): Response
    {
        $products = Product::query()
            ->with('location:id,code,zone,rack,level')
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Product $p) => $this->serializeProduct($p));

        $locations = Location::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'zone', 'rack', 'level']);

        $recentMovements = StockMovement::query()
            ->with(['product:id,sku,name', 'user:id,name'])
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(fn (StockMovement $m) => $this->serializeMovement($m));

        return Inertia::render('Warehouse/Stock/Adjustment', [
            'products' => $products,
            'locations' => $locations,
            'recentMovements' => $recentMovements,
            'selectedProductId' => $request->integer('product_id') ?: null,
        ]);
    }

    /**
     * Store Penyesuaian Stok (Rusak / Hilang / Koreksi Tambah).
     */
    public function storeAdjustment(StoreStockAdjustmentRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $product = Product::query()->findOrFail((int) $validated['product_id']);

        try {
            $movement = $this->stockService->adjustStock(
                product: $product,
                adjustmentType: (string) $validated['adjustment_type'],
                qty: (int) $validated['qty'],
                reason: (string) $validated['reason'],
                userId: (int) $request->user()->id,
            );
        } catch (InsufficientStockException|InvalidArgumentException $e) {
            return back()->withErrors(['qty' => $e->getMessage()])->withInput();
        }

        return back()->with('success', "Penyesuaian stok {$product->sku} tersimpan. Saldo fisik sekarang {$movement->balance_physical_after} pcs.");
    }

    /**
     * Store Pindah Rak.
     */
    public function moveRack(MoveRackRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $product = Product::query()->findOrFail((int) $validated['product_id']);

        try {
            $this->stockService->moveRack(
                product: $product,
                targetLocationCode: (string) $validated['target_location_code'],
                qtyMoved: isset($validated['qty_moved']) ? (int) $validated['qty_moved'] : null,
                reason: $validated['reason'] ?? null,
                userId: (int) $request->user()->id,
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['target_location_code' => $e->getMessage()])->withInput();
        }

        $target = strtoupper(trim((string) $validated['target_location_code']));

        return back()->with('success', "Lokasi rak {$product->sku} berhasil dipindahkan ke {$target}.");
    }

    /**
     * Store Stock Opname session.
     */
    public function storeOpname(StoreStockOpnameRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $result = $this->stockService->completeOpname(
                items: $validated['items'],
                opnameDate: (string) $validated['opname_date'],
                userId: (int) $request->user()->id,
            );
        } catch (InsufficientStockException|InvalidArgumentException $e) {
            return back()->withErrors(['items' => $e->getMessage()])->withInput();
        }

        return back()->with('success', "Stock opname selesai: {$result['total_checked']} produk diperiksa, {$result['adjusted_count']} produk disesuaikan.");
    }

    /**
     * Lookup product by barcode, SKU, or name (for HID scanner / camera scan).
     */
    public function lookupProduct(Request $request): JsonResponse
    {
        $query = trim((string) $request->input('q', ''));
        if ($query === '') {
            return response()->json(['products' => []]);
        }

        $exact = Product::query()
            ->with('location:id,code')
            ->where('is_active', true)
            ->where(function ($q) use ($query) {
                $q->where('barcode', $query)
                    ->orWhere('sku', strtoupper($query));
            })
            ->first();

        if ($exact) {
            return response()->json([
                'exact' => $this->serializeProduct($exact),
                'products' => [$this->serializeProduct($exact)],
            ]);
        }

        $matches = Product::query()
            ->with('location:id,code')
            ->where('is_active', true)
            ->where(function ($q) use ($query) {
                $q->where('name', 'like', "%{$query}%")
                    ->orWhere('sku', 'like', "%{$query}%")
                    ->orWhere('barcode', 'like', "%{$query}%");
            })
            ->orderBy('name')
            ->limit(15)
            ->get()
            ->map(fn (Product $p) => $this->serializeProduct($p));

        return response()->json([
            'exact' => null,
            'products' => $matches,
        ]);
    }

    /**
     * Export Kartu Stok (Stock Movements) as CSV.
     */
    public function exportMovements(Request $request): StreamedResponse
    {
        $search = trim((string) $request->input('search', ''));
        $movementType = trim((string) $request->input('movement_type', ''));
        $productId = $request->integer('product_id') ?: null;

        $query = StockMovement::query()
            ->with(['product:id,sku,name', 'user:id,name'])
            ->orderByDesc('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('reason', 'like', "%{$search}%")
                    ->orWhereHas('product', function ($pq) use ($search) {
                        $pq->where('name', 'like', "%{$search}%")
                            ->orWhere('sku', 'like', "%{$search}%");
                    });
            });
        }

        if ($movementType !== '' && $movementType !== 'all') {
            $query->where('type', $movementType);
        }

        if ($productId) {
            $query->where('product_id', $productId);
        }

        $filename = 'kartu-stok-'.now('Asia/Jakarta')->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['Waktu (WIB)', 'Jenis', 'SKU', 'Nama Produk', 'Qty', 'Saldo Fisik', 'Saldo Dipesan', 'Petugas', 'Alasan / Catatan'], ';');

            $query->chunk(200, function ($rows) use ($handle) {
                foreach ($rows as $row) {
                    fputcsv($handle, [
                        $row->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
                        $this->typeLabel($row->type),
                        $row->product?->sku ?? '-',
                        $row->product?->name ?? '-',
                        $row->qty,
                        $row->balance_physical_after,
                        $row->balance_reserved_after,
                        $row->user?->name ?? '-',
                        $row->reason ?? '-',
                    ], ';');
                }
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeProduct(Product $p): array
    {
        return [
            'id' => $p->id,
            'sku' => $p->sku,
            'name' => $p->name,
            'barcode' => $p->barcode,
            'hpp' => (float) $p->hpp,
            'stock_physical' => (int) $p->stock_physical,
            'stock_reserved' => (int) $p->stock_reserved,
            'stock_available' => max(0, (int) $p->stock_physical - (int) $p->stock_reserved),
            'stock_min' => (int) $p->stock_min,
            'location_code' => $p->location?->code ?? '-',
            'unit' => $p->unit ?? 'pcs',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeMovement(StockMovement $m): array
    {
        return [
            'id' => $m->id,
            'created_at_wib' => $m->created_at?->timezone('Asia/Jakarta')->translatedFormat('d M H.i') ?? '-',
            'type' => $m->type,
            'type_label' => $this->typeLabel($m->type),
            'product_id' => $m->product_id,
            'sku' => $m->product?->sku ?? '-',
            'product_name' => $m->product?->name ?? '-',
            'qty' => (int) $m->qty,
            'balance_physical_after' => (int) $m->balance_physical_after,
            'balance_reserved_after' => (int) $m->balance_reserved_after,
            'user_name' => $m->user?->name ?? 'Sistem',
            'reason' => $m->reason ?? '-',
        ];
    }

    protected function typeLabel(string $type): string
    {
        return match ($type) {
            'in' => 'Barang masuk',
            'reserved' => 'Dipesan',
            'released' => 'Batal pesan',
            'out' => 'Keluar',
            'adjustment' => 'Penyesuaian',
            'return_in' => 'Retur masuk',
            'rack_move' => 'Pindah rak',
            default => ucfirst($type),
        };
    }

    protected function generateNoteNo(): string
    {
        $prefix = 'NT-'.now('Asia/Jakarta')->format('ymd').'-';
        $countToday = StockMovement::query()
            ->where('type', 'in')
            ->where('created_at', '>=', now('Asia/Jakarta')->startOfDay()->utc())
            ->count();

        return $prefix.str_pad((string) ($countToday + 1), 3, '0', STR_PAD_LEFT);
    }
}
