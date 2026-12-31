<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Http\Requests\Warehouse\CompletePackingRequest;
use App\Http\Requests\Warehouse\ScanPackingItemRequest;
use App\Http\Requests\Warehouse\StartPackingRequest;
use App\Models\Courier;
use App\Models\Order;
use App\Models\PrintSetting;
use App\Models\Store;
use App\Services\Marketplace\ShippingLabelService;
use App\Services\WarehouseQueueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class QueueController extends Controller
{
    public function __construct(
        private readonly WarehouseQueueService $queueService,
        private readonly ShippingLabelService $shippingLabelService,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['store_id', 'courier_id', 'tanggal', 'search', 'status_gudang']);
        $data = $this->queueService->getQueueData($filters);

        return Inertia::render('Warehouse/Queue/Index', [
            'orders' => $data['orders'],
            'counts' => $data['counts'],
            'nextSession' => $data['nextSession'],
            'overdueCount' => $data['overdueCount'],
            'selectableIds' => $data['selectableIds'],
            'filters' => $filters,
            'stores' => Store::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'platform', 'sync_mode']),
            'couriers' => Courier::query()->where('is_active', true)->orderBy('official_name')->get(['id', 'official_name']),
            'activePrintSetting' => \App\Models\PrintSetting::query()
                ->where('is_active', true)
                ->first(['id', 'name', 'paper_size', 'printer_type']),
        ]);
    }

    public function pickingList(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_ids' => ['required', 'array', 'min:1'],
            'order_ids.*' => ['integer'],
        ]);

        $picking = $this->queueService->getPickingList($validated['order_ids']);

        return response()->json($picking);
    }

    public function startPacking(StartPackingRequest $request): RedirectResponse
    {
        $updated = $this->queueService->startPacking(
            $request->validated('order_ids'),
            (int) $request->user()->id
        );

        return back()->with('success', "{$updated} order masuk ke status Proses Packing.");
    }

    public function showPacking(Order $order): Response
    {
        $order->load([
            'store:id,name,platform',
            'courier:id,official_name',
            'items.product:id,sku,name,barcode,photo_path,location_id,packing_notes,weight_g',
            'items.product.location:id,code',
        ]);

        $nextOrder = Order::query()
            ->where('id', '!=', $order->id)
            ->where('status_pesanan', '!=', 'dibatalkan')
            ->whereIn('status_gudang', ['menunggu_packing', 'proses_packing'])
            ->orderBy('created_at', 'asc')
            ->first(['id', 'no_pesanan']);

        return Inertia::render('Warehouse/Packing/Show', [
            'order' => [
                'id' => $order->id,
                'no_pesanan' => $order->no_pesanan,
                'no_resi' => $order->no_resi,
                'nama_penerima' => $order->nama_penerima,
                'catatan' => $order->catatan,
                'status_gudang' => $order->status_gudang,
                'status_pesanan' => $order->status_pesanan,
                'pickup_session' => $order->pickup_session,
                'created_at' => $order->created_at?->toIso8601String(),
                'store' => $order->store,
                'courier' => $order->courier,
                'items' => $order->items->map(fn ($item) => [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'qty' => $item->qty,
                    'scanned_qty' => $item->scanned_qty,
                    'product' => $item->product ? [
                        'id' => $item->product->id,
                        'sku' => $item->product->sku,
                        'name' => $item->product->name,
                        'barcode' => $item->product->barcode,
                        'photo_path' => $item->product->photo_path,
                        'packing_notes' => $item->product->packing_notes,
                        'weight_g' => $item->product->weight_g,
                        'rack_code' => $item->product->location?->code ?? '-',
                    ] : null,
                ])->values(),
            ],
            'nextOrder' => $nextOrder,
        ]);
    }

    public function scanItem(ScanPackingItemRequest $request, Order $order): JsonResponse
    {
        $result = $this->queueService->scanItem(
            $order,
            $request->validated('code'),
            (int) $request->user()->id
        );

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function updateTracking(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'no_resi' => ['required', 'string', 'max:100'],
        ], [
            'no_resi.required' => 'Nomor resi tidak boleh kosong.',
        ]);

        $updated = $this->queueService->updateTrackingNo(
            $order,
            $validated['no_resi'],
            (int) $request->user()->id
        );

        return response()->json([
            'ok' => true,
            'no_resi' => $updated->no_resi,
            'message' => 'Nomor resi berhasil disimpan.',
        ]);
    }

    public function completePacking(CompletePackingRequest $request, Order $order): RedirectResponse
    {
        $this->queueService->completePacking(
            $order,
            $request->validated('no_resi'),
            (int) $request->user()->id
        );

        return redirect()
            ->route('warehouse.queue.index')
            ->with('success', "Packing pesanan {$order->no_pesanan} selesai. Paket siap diserahkan ke kurir.");
    }

    public function printPreview(Request $request, Order $order): Response
    {
        $order->load([
            'store:id,name,platform',
            'courier:id,official_name',
            'items.product:id,sku,name,barcode,weight_g,location_id',
            'items.product.location:id,code',
        ]);

        $printSettings = PrintSetting::query()
            ->orderBy('document_type')
            ->get()
            ->groupBy('document_type');

        return Inertia::render('Warehouse/Print/Preview', [
            'order' => [
                'id' => $order->id,
                'no_pesanan' => $order->no_pesanan,
                'no_resi' => $order->no_resi,
                'nama_penerima' => $order->nama_penerima,
                'pickup_session' => $order->pickup_session,
                'store' => $order->store,
                'courier' => $order->courier,
                'items' => $order->items->map(fn ($item) => [
                    'id' => $item->id,
                    'qty' => $item->qty,
                    'sku' => $item->product?->sku ?? '-',
                    'name' => $item->product?->name ?? '-',
                    'barcode' => $item->product?->barcode ?? $item->product?->sku ?? '-',
                    'weight_g' => $item->product?->weight_g ?? 0,
                    'rack_code' => $item->product?->location?->code ?? '-',
                ])->values(),
            ],
            'printSettings' => $printSettings,
            'initialTab' => $request->query('tab', 'label_resi'),
        ]);
    }

    public function downloadLabel(Order $order): BinaryFileResponse
    {
        $relativePath = $this->shippingLabelService->ensureLabelPdf($order);
        $fullPath = Storage::disk('local')->path($relativePath);
        $filename = 'label-' . preg_replace('/[^A-Za-z0-9\-_]/', '_', $order->no_pesanan) . '.pdf';

        return response()->file($fullPath, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
        ]);
    }

    public function downloadBatchLabels(Request $request): BinaryFileResponse|RedirectResponse
    {
        $validated = $request->validate([
            'order_ids' => ['required', 'array', 'min:1', 'max:100'],
            'order_ids.*' => ['integer', 'exists:orders,id'],
        ]);

        $orders = Order::query()
            ->with('store')
            ->whereIn('id', $validated['order_ids'])
            ->get();

        $result = $this->shippingLabelService->createBatchLabelZip($orders);

        if ($result['count'] === 0) {
            if (file_exists($result['zip_path'])) {
                @unlink($result['zip_path']);
            }

            return back()->with('error', 'Tidak ada label PDF yang berhasil diunduh.');
        }

        return response()->download(
            $result['zip_path'],
            'batch-labels-' . now()->format('Ymd-His') . '.zip'
        )->deleteFileAfterSend(true);
    }
}
