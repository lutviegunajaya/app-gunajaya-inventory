<?php

namespace App\Http\Controllers;

use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Models\AppSetting;
use App\Models\HppHistory;
use App\Models\Location;
use App\Models\PrintSetting;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\PricingService;
use App\Services\ProductService;
use Database\Seeders\AppSettingSeeder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        protected ProductService $productService,
        protected PricingService $pricingService,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Product::class);

        $search = trim((string) $request->input('search', ''));
        $category = trim((string) $request->input('category', ''));
        $rack = trim((string) $request->input('rack', ''));
        $lowStockOnly = $request->boolean('low_stock');
        $status = (string) $request->input('status', 'all');

        $query = $this->buildFilteredQuery($search, $category, $rack, $lowStockOnly, $status)
            ->with(['location', 'priceTiers']);

        $products = $query
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->paginate(50)
            ->withQueryString();

        $pendingSuggestions = HppHistory::query()
            ->whereIn('product_id', $products->getCollection()->pluck('id'))
            ->where('status', 'pending')
            ->orderByDesc('id')
            ->get()
            ->groupBy('product_id')
            ->map(fn ($items) => $items->first());

        $feeSetting = $this->pricingService->getActiveFeeSetting();
        $hppLimit = (float) AppSetting::getValue('wholesale_hpp_limit', (float) $feeSetting->wholesale_hpp_limit);

        $products->through(function (Product $product) use ($pendingSuggestions) {
            $pricing = $this->pricingService->calculateSuggestedPrices((float) $product->hpp);
            $pending = $pendingSuggestions->get($product->id);

            return [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'category' => $product->category,
                'barcode' => $product->barcode,
                'photo_url' => $this->formatPhotoUrl($product->photo_path),
                'location_code' => $product->location?->code,
                'stock_physical' => $product->stock_physical,
                'stock_reserved' => $product->stock_reserved,
                'stock_available' => $product->stock_available,
                'stock_min' => $product->stock_min,
                'is_low_stock' => $product->is_active && $product->stock_available > 0 && $product->stock_available <= $product->stock_min,
                'is_out_of_stock' => $product->stock_available <= 0,
                'hpp' => (float) $product->hpp,
                'suggested_price' => $pricing['suggested_price'],
                'is_wholesale' => $pricing['is_wholesale'],
                'default_min_qty' => $pricing['default_min_qty'],
                'tiers' => $pricing['tiers'],
                'pending_hpp_suggestion' => $pending ? [
                    'id' => $pending->id,
                    'suggested_hpp' => (float) $pending->new_hpp,
                    'reference_note' => $pending->reference_note,
                ] : null,
                'unit' => $product->unit,
                'is_active' => $product->is_active,
            ];
        });

        $lowStockCount = Product::query()
            ->where('is_active', true)
            ->whereRaw('(stock_physical - stock_reserved) <= stock_min')
            ->count();

        $categories = Product::query()
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->values();

        $locations = Location::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code']);

        $totalProductCount = Product::query()->count();

        return Inertia::render('Products/Index', [
            'products' => $products,
            'filters' => [
                'search' => $search,
                'category' => $category,
                'rack' => $rack,
                'low_stock' => $lowStockOnly,
                'status' => $status,
            ],
            'categories' => $categories,
            'locations' => $locations,
            'lowStockCount' => $lowStockCount,
            'totalProductCount' => $totalProductCount,
            'wholesaleHppLimit' => $hppLimit,
            'canEdit' => $request->user()->isAdmin(),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Product::class);

        return Inertia::render('Products/Form', [
            'product' => null,
            'pendingSuggestion' => null,
            'hppHistories' => [],
            'locations' => Location::query()->where('is_active', true)->orderBy('code')->pluck('code'),
            'categories' => Product::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'pricingConfig' => $this->getPricingConfig(),
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $this->authorize('create', Product::class);

        $product = $this->productService->createProduct(
            $request->validated(),
            $request->user()->id,
            $request->file('photo'),
        );

        return redirect()
            ->route('products.show', $product)
            ->with('success', "Produk {$product->name} ({$product->sku}) berhasil ditambahkan.");
    }

    public function show(Request $request, Product $product): Response
    {
        $this->authorize('view', $product);

        $product->load(['location', 'priceTiers']);
        $pricing = $this->pricingService->calculateSuggestedPrices((float) $product->hpp);

        $period = (string) $request->input('period', '3m');
        $periodStart = match ($period) {
            '1m' => now()->subMonth(),
            '3m' => now()->subMonths(3),
            '6m' => now()->subMonths(6),
            default => null,
        };

        $stockReceiptsQuery = StockMovement::query()
            ->with('user:id,name')
            ->where('product_id', $product->id)
            ->whereIn('type', ['in', 'adjustment'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($periodStart !== null) {
            $stockReceiptsQuery->where('created_at', '>=', $periodStart);
        }

        $stockReceipts = $stockReceiptsQuery->limit(100)->get();

        $hppByNote = HppHistory::query()
            ->where('product_id', $product->id)
            ->where('source', 'goods_receipt')
            ->whereNotNull('reference_note')
            ->get()
            ->keyBy('reference_note');

        $receiptRows = $stockReceipts->map(function (StockMovement $m) use ($hppByNote) {
            $matchedHpp = null;
            $supplier = null;
            if ($m->type === 'in' && $m->reason) {
                foreach ($hppByNote as $note => $history) {
                    if (str_contains($m->reason, (string) $note)) {
                        $matchedHpp = (float) $history->new_hpp;
                        $supplier = $history->supplier;
                        break;
                    }
                }
            }

            return [
                'id' => $m->id,
                'date' => $m->created_at?->toIso8601String(),
                'type' => $m->type,
                'type_label' => match ($m->type) {
                    'in' => 'Barang masuk',
                    'adjustment' => 'Penyesuaian',
                    default => $m->type,
                },
                'qty' => $m->qty,
                'buy_hpp' => $matchedHpp,
                'supplier' => $supplier,
                'user_name' => $m->user?->name ?? '-',
                'balance_after' => $m->balance_physical_after,
                'reason' => $m->reason,
            ];
        });

        $totalInQty = $stockReceipts->where('type', 'in')->sum('qty');
        $totalInCount = $stockReceipts->where('type', 'in')->count();

        $hppHistories = HppHistory::query()
            ->with(['recorder:id,name', 'applier:id,name'])
            ->where('product_id', $product->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (HppHistory $h) => [
                'id' => $h->id,
                'date' => ($h->applied_at ?? $h->created_at)?->toIso8601String(),
                'source' => $h->source,
                'source_label' => $h->source === 'goods_receipt' ? 'Barang masuk' : 'Manual Admin',
                'old_hpp' => (float) $h->old_hpp,
                'new_hpp' => (float) $h->new_hpp,
                'status' => $h->status,
                'reference_note' => $h->reference_note,
                'supplier' => $h->supplier,
                'recorded_by_name' => $h->recorder?->name ?? '-',
                'applied_by_name' => $h->applier?->name ?? '-',
            ]);

        $stockCard = StockMovement::query()
            ->with('user:id,name')
            ->where('product_id', $product->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(150)
            ->get()
            ->map(fn (StockMovement $m) => [
                'id' => $m->id,
                'date' => $m->created_at?->toIso8601String(),
                'type' => $m->type,
                'type_label' => match ($m->type) {
                    'in' => 'Barang masuk',
                    'reserved' => 'Dipesan (Order)',
                    'released' => 'Dilepas (Batal)',
                    'out' => 'Keluar (Kurir)',
                    'adjustment' => 'Penyesuaian',
                    'return_in' => 'Retur layak jual',
                    'rack_move' => 'Pindah rak',
                    default => $m->type,
                },
                'qty' => $m->qty,
                'balance_physical_after' => $m->balance_physical_after,
                'balance_reserved_after' => $m->balance_reserved_after,
                'reason' => $m->reason,
                'user_name' => $m->user?->name ?? '-',
            ]);

        $feeSetting = $this->pricingService->getActiveFeeSetting();
        $hppLimit = (float) AppSetting::getValue('wholesale_hpp_limit', (float) $feeSetting->wholesale_hpp_limit);

        return Inertia::render('Products/Show', [
            'product' => [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'category' => $product->category,
                'barcode' => $product->barcode,
                'photo_url' => $this->formatPhotoUrl($product->photo_path),
                'location_code' => $product->location?->code ?? '-',
                'stock_physical' => $product->stock_physical,
                'stock_reserved' => $product->stock_reserved,
                'stock_available' => $product->stock_available,
                'stock_min' => $product->stock_min,
                'unit' => $product->unit,
                'weight_g' => $product->weight_g,
                'dimensions_cm' => $product->dimensions_cm,
                'packing_notes' => $product->packing_notes,
                'hpp' => (float) $product->hpp,
                'suggested_price' => $pricing['suggested_price'],
                'is_wholesale' => $pricing['is_wholesale'],
                'tiers' => $pricing['tiers'],
                'is_active' => $product->is_active,
            ],
            'period' => $period,
            'receiptSummary' => [
                'total_qty' => $totalInQty,
                'total_count' => $totalInCount,
            ],
            'receiptRows' => $receiptRows,
            'hppHistories' => $hppHistories,
            'stockCard' => $stockCard,
            'wholesaleHppLimit' => $hppLimit,
            'canEdit' => $request->user()->isAdmin(),
        ]);
    }

    public function edit(Request $request, Product $product): Response
    {
        $this->authorize('update', $product);

        $product->load(['location', 'priceTiers']);

        $pending = HppHistory::query()
            ->with('recorder:id,name,role')
            ->where('product_id', $product->id)
            ->where('status', 'pending')
            ->orderByDesc('id')
            ->first();

        $pendingPayload = null;
        if ($pending) {
            $currentPricing = $this->pricingService->calculateSuggestedPrices((float) $product->hpp);
            $suggestedPricing = $this->pricingService->calculateSuggestedPrices((float) $pending->new_hpp);
            $hppDiff = (float) $pending->new_hpp - (float) $product->hpp;

            $pendingPayload = [
                'id' => $pending->id,
                'suggested_hpp' => (float) $pending->new_hpp,
                'reference_note' => $pending->reference_note,
                'supplier' => $pending->supplier,
                'recorded_at' => $pending->created_at?->toIso8601String(),
                'recorded_by_name' => $pending->recorder?->name ?? 'Gudang',
                'recorded_by_role' => $pending->recorder?->role ?? 'gudang',
                'current_suggested_price' => $currentPricing['suggested_price'],
                'new_suggested_price' => $suggestedPricing['suggested_price'],
                'is_wholesale' => $suggestedPricing['is_wholesale'],
                'inventory_value_diff' => round($hppDiff * $product->stock_physical),
            ];
        }

        $hppHistories = HppHistory::query()
            ->with(['recorder:id,name', 'applier:id,name'])
            ->where('product_id', $product->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (HppHistory $h) => [
                'id' => $h->id,
                'date' => ($h->applied_at ?? $h->created_at)?->toIso8601String(),
                'source_label' => $h->source === 'goods_receipt' ? 'Barang masuk' : 'Manual Admin',
                'old_hpp' => (float) $h->old_hpp,
                'new_hpp' => (float) $h->new_hpp,
                'status' => $h->status,
                'reference_note' => $h->reference_note,
                'applied_by_name' => $h->applier?->name ?? $h->recorder?->name ?? '-',
            ]);

        return Inertia::render('Products/Form', [
            'product' => [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'category' => $product->category ?? '',
                'barcode' => $product->barcode ?? '',
                'photo_url' => $this->formatPhotoUrl($product->photo_path),
                'location_code' => $product->location?->code ?? '',
                'stock_physical' => $product->stock_physical,
                'stock_reserved' => $product->stock_reserved,
                'stock_available' => $product->stock_available,
                'stock_min' => $product->stock_min,
                'unit' => $product->unit,
                'weight_g' => $product->weight_g,
                'dimensions_cm' => $product->dimensions_cm ?? '',
                'packing_notes' => $product->packing_notes ?? '',
                'hpp' => (float) $product->hpp,
                'is_active' => $product->is_active,
            ],
            'pendingSuggestion' => $pendingPayload,
            'hppHistories' => $hppHistories,
            'locations' => Location::query()->where('is_active', true)->orderBy('code')->pluck('code'),
            'categories' => Product::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'pricingConfig' => $this->getPricingConfig(),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $this->authorize('update', $product);

        $updated = $this->productService->updateProduct(
            $product,
            $request->validated(),
            $request->user()->id,
            $request->file('photo'),
        );

        return redirect()
            ->route('products.edit', $updated)
            ->with('success', "Perubahan pada produk {$updated->name} berhasil disimpan.");
    }

    public function toggleActive(Request $request, Product $product): RedirectResponse
    {
        $this->authorize('update', $product);

        $updated = $this->productService->toggleActive($product, $request->user()->id);

        return back()->with(
            'success',
            $updated->is_active
                ? "Produk {$updated->name} diaktifkan kembali."
                : "Produk {$updated->name} dinonaktifkan dan tidak bisa diorder."
        );
    }

    public function applyHppSuggestion(Request $request, Product $product, HppHistory $hppHistory): RedirectResponse
    {
        $this->authorize('updateHpp', $product);

        $updated = $this->productService->applyHppSuggestion($product, $hppHistory, $request->user()->id);

        return back()->with(
            'success',
            'Saran HPP Rp'.number_format((float) $updated->hpp, 0, ',', '.')." berhasil diterapkan untuk {$updated->name}."
        );
    }

    public function ignoreHppSuggestion(Request $request, Product $product, HppHistory $hppHistory): RedirectResponse
    {
        $this->authorize('updateHpp', $product);

        $this->productService->ignoreHppSuggestion($product, $hppHistory, $request->user()->id);

        return back()->with('success', 'Saran HPP diabaikan. HPP aktif tidak berubah.');
    }

    private function formatPhotoUrl(?string $photoPath): ?string
    {
        if (! $photoPath) {
            return null;
        }

        $cleanPath = ltrim($photoPath, '/');
        if (str_starts_with($cleanPath, 'storage/')) {
            return '/' . $cleanPath;
        }

        return '/storage/' . $cleanPath;
    }

    public function generateBarcode(Request $request): JsonResponse
    {
        $this->authorize('create', Product::class);

        return response()->json([
            'barcode' => $this->productService->generateUniqueBarcode(),
        ]);
    }

    public function printLabels(Request $request): Response
    {
        $this->authorize('viewAny', Product::class);

        $idsParam = $request->input('ids', '');
        $ids = collect(is_array($idsParam) ? $idsParam : explode(',', (string) $idsParam))
            ->map(fn ($id) => (int) trim((string) $id))
            ->filter(fn ($id) => $id > 0)
            ->values();

        $query = Product::query()->with('location');
        if ($ids->isNotEmpty()) {
            $query->whereIn('id', $ids);
        } else {
            $query->where('is_active', true)->limit(20);
        }

        $products = $query->orderBy('sku')->get()->map(fn (Product $p) => [
            'id' => $p->id,
            'sku' => $p->sku,
            'name' => $p->name,
            'barcode' => $p->barcode ?: $p->sku,
            'location_code' => $p->location?->code ?? '-',
        ]);

        $printSetting = PrintSetting::query()
            ->where('document_type', 'product_label')
            ->where('is_default', true)
            ->where('is_active', true)
            ->first();

        return Inertia::render('Products/PrintLabels', [
            'products' => $products,
            'paperSize' => $printSetting?->paper_size ?? '58x40mm',
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Product::class);

        $idsParam = $request->input('ids', '');
        $ids = collect(is_array($idsParam) ? $idsParam : explode(',', (string) $idsParam))
            ->map(fn ($id) => (int) trim((string) $id))
            ->filter(fn ($id) => $id > 0)
            ->values();

        if ($ids->isNotEmpty()) {
            $query = Product::query()->whereIn('id', $ids)->with('location');
        } else {
            $query = $this->buildFilteredQuery(
                trim((string) $request->input('search', '')),
                trim((string) $request->input('category', '')),
                trim((string) $request->input('rack', '')),
                $request->boolean('low_stock'),
                (string) $request->input('status', 'all'),
            )->with('location');
        }

        $products = $query->orderBy('sku')->get();

        return response()->streamDownload(function () use ($products) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'SKU',
                'Nama Produk',
                'Kategori',
                'Barcode',
                'Lokasi Rak',
                'Stok Fisik',
                'Stok Dipesan',
                'Stok Tersedia',
                'Stok Minimum',
                'HPP (Rp)',
                'Harga Saran (Rp)',
                'Status',
            ], ';');

            foreach ($products as $product) {
                $pricing = $this->pricingService->calculateSuggestedPrices((float) $product->hpp);
                fputcsv($handle, [
                    $product->sku,
                    $product->name,
                    $product->category ?? '-',
                    $product->barcode ?? '-',
                    $product->location?->code ?? '-',
                    $product->stock_physical,
                    $product->stock_reserved,
                    $product->stock_available,
                    $product->stock_min,
                    (int) round((float) $product->hpp),
                    $pricing['suggested_price'],
                    $product->is_active ? 'Aktif' : 'Nonaktif',
                ], ';');
            }

            fclose($handle);
        }, 'katalog-produk-'.now('Asia/Jakarta')->format('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportStockHistory(Request $request, Product $product): StreamedResponse
    {
        $this->authorize('view', $product);

        $movements = StockMovement::query()
            ->with('user:id,name')
            ->where('product_id', $product->id)
            ->whereIn('type', ['in', 'adjustment'])
            ->orderByDesc('created_at')
            ->get();

        return response()->streamDownload(function () use ($movements) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'Tanggal (WIB)',
                'Jenis',
                'Jumlah',
                'Saldo Fisik Setelah',
                'Petugas',
                'Keterangan',
            ], ';');

            foreach ($movements as $m) {
                fputcsv($handle, [
                    $m->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
                    $m->type === 'in' ? 'Barang masuk' : 'Penyesuaian',
                    $m->qty,
                    $m->balance_physical_after,
                    $m->user?->name ?? '-',
                    $m->reason ?? '-',
                ], ';');
            }

            fclose($handle);
        }, "riwayat-stok-{$product->sku}-".now('Asia/Jakarta')->format('Ymd').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<Product>
     */
    protected function buildFilteredQuery(
        string $search,
        string $category,
        string $rack,
        bool $lowStockOnly,
        string $status,
    ) {
        $query = Product::query();

        if ($search !== '') {
            $like = '%'.strtolower($search).'%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(sku) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(barcode, \'\')) LIKE ?', [$like]);
            });
        }

        if ($category !== '') {
            $query->where('category', $category);
        }

        if ($rack !== '') {
            $query->whereHas('location', fn ($q) => $q->where('code', $rack));
        }

        if ($lowStockOnly) {
            $query->where('is_active', true)
                ->whereRaw('(stock_physical - stock_reserved) <= stock_min');
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getPricingConfig(): array
    {
        $fee = $this->pricingService->getActiveFeeSetting();
        $divisor = $this->pricingService->calculateDivisor($fee);
        $fixedTotal = (float) $fee->marketplace_fixed_fee + (float) $fee->packing_fee;
        $hppLimit = (float) AppSetting::getValue('wholesale_hpp_limit', (float) $fee->wholesale_hpp_limit);
        $tiers = AppSetting::getValue('wholesale_tiers', AppSettingSeeder::defaultValues()['wholesale_tiers']);

        return [
            'divisor' => $divisor,
            'fixed_total' => $fixedTotal,
            'wholesale_hpp_limit' => $hppLimit,
            'tiers' => $tiers,
        ];
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer', 'exists:products,id'],
        ]);

        $ids = array_values(array_unique($validated['product_ids']));

        $blockedProductIds = \App\Models\OrderItem::query()
            ->whereIn('product_id', $ids)
            ->whereHas('order', fn ($q) => $q->whereNotIn('status_pesanan', ['selesai', 'dibatalkan', 'retur']))
            ->distinct()
            ->pluck('product_id')
            ->all();

        $deletableIds = array_values(array_diff($ids, $blockedProductIds));

        if (empty($deletableIds)) {
            return back()->with('error', 'Produk terpilih tidak dapat dihapus karena masih terikat pada pesanan aktif.');
        }

        $deletedCount = 0;
        \Illuminate\Support\Facades\DB::transaction(function () use ($deletableIds, &$deletedCount) {
            $products = Product::whereIn('id', $deletableIds)->get();
            foreach ($products as $product) {
                $product->delete();
                $deletedCount++;
            }
        });

        app(\App\Services\CacheInvalidationService::class)->invalidateStock();

        if (! empty($blockedProductIds)) {
            return back()->with(
                'warning',
                "{$deletedCount} produk berhasil dihapus. ".count($blockedProductIds).' produk dilewati karena masih terikat pada pesanan aktif.'
            );
        }

        return back()->with('success', "{$deletedCount} produk berhasil dihapus.");
    }
}
