<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Http\Requests\Warehouse\BulkHandoverRequest;
use App\Models\Courier;
use App\Models\HandoverLog;
use App\Models\Order;
use App\Services\HandoverService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class HandoverController extends Controller
{
    public function __construct(
        private readonly HandoverService $handoverService,
    ) {}

    /**
     * Layar 5 — Serah Terima Kurir (Desktop).
     */
    public function index(Request $request): Response
    {
        $nowWib = Carbon::now('Asia/Jakarta');
        $todayWib = $nowWib->toDateString();

        $couriers = Courier::query()
            ->where('is_active', true)
            ->orderBy('official_name')
            ->get()
            ->map(function (Courier $courier) use ($nowWib, $todayWib) {
                $sessions = is_array($courier->pickup_sessions) && ! empty($courier->pickup_sessions)
                    ? $courier->pickup_sessions
                    : ['16:00'];

                $nearestSession = $this->resolveNearestSession($sessions, $nowWib);

                $handedOverToday = HandoverLog::query()
                    ->where('courier_id', $courier->id)
                    ->whereDate('handover_date', $todayWib)
                    ->whereNull('cancelled_at')
                    ->count();

                $pendingPackedCount = Order::query()
                    ->where('courier_id', $courier->id)
                    ->where('status_gudang', 'proses_packing')
                    ->where('status_pesanan', '!=', 'dibatalkan')
                    ->count();

                $totalTarget = $handedOverToday + $pendingPackedCount;

                return [
                    'id' => $courier->id,
                    'official_name' => $courier->official_name,
                    'pickup_sessions' => $sessions,
                    'nearest_session' => $nearestSession,
                    'ready_before_minutes' => $courier->ready_before_minutes ?? 60,
                    'handed_over_count' => $handedOverToday,
                    'pending_packed_count' => $pendingPackedCount,
                    'total_count' => $totalTarget,
                ];
            });

        $activeCourierId = $request->integer('courier_id') ?: ($couriers->first()['id'] ?? null);
        $activeCourier = $couriers->firstWhere('id', $activeCourierId) ?? $couriers->first();
        $activeSession = $request->string('session')->toString()
            ?: ($activeCourier['nearest_session'] ?? '16:00');

        $pendingPackedOrders = [];
        if ($activeCourier) {
            $pendingPackedOrders = Order::query()
                ->with(['store:id,name', 'courier:id,official_name'])
                ->where('courier_id', $activeCourier['id'])
                ->where('status_gudang', 'proses_packing')
                ->where('status_pesanan', '!=', 'dibatalkan')
                ->orderBy('updated_at')
                ->limit(100)
                ->get()
                ->map(fn (Order $order) => [
                    'id' => $order->id,
                    'order_no' => $order->no_pesanan,
                    'store_name' => $order->store?->name ?? '-',
                    'courier_id' => $order->courier_id,
                    'courier_name' => $order->courier?->official_name ?? '-',
                    'tracking_no' => $order->no_resi,
                    'warehouse_status' => $order->status_gudang,
                    'packed_at' => $order->updated_at?->setTimezone('Asia/Jakarta')->format('H.i'),
                ]);
        }

        return Inertia::render('Warehouse/Handover/Index', [
            'couriers' => $couriers->values(),
            'activeCourierId' => $activeCourier['id'] ?? null,
            'activeSession' => $activeSession,
            'pendingPackedOrders' => $pendingPackedOrders,
            'serverTimeWib' => $nowWib->toIso8601String(),
        ]);
    }

    /**
     * Layar 21 — Scan Serah Terima (HP).
     */
    public function mobile(Request $request): Response
    {
        $nowWib = Carbon::now('Asia/Jakarta');
        $todayWib = $nowWib->toDateString();

        $couriers = Courier::query()
            ->where('is_active', true)
            ->orderBy('official_name')
            ->get()
            ->map(function (Courier $courier) use ($nowWib, $todayWib) {
                $sessions = is_array($courier->pickup_sessions) && ! empty($courier->pickup_sessions)
                    ? $courier->pickup_sessions
                    : ['16:00'];
                $nearestSession = $this->resolveNearestSession($sessions, $nowWib);

                $handedOverToday = HandoverLog::query()
                    ->where('courier_id', $courier->id)
                    ->whereDate('handover_date', $todayWib)
                    ->whereNull('cancelled_at')
                    ->count();

                $pendingPackedCount = Order::query()
                    ->where('courier_id', $courier->id)
                    ->where('status_gudang', 'proses_packing')
                    ->where('status_pesanan', '!=', 'dibatalkan')
                    ->count();

                return [
                    'id' => $courier->id,
                    'official_name' => $courier->official_name,
                    'pickup_sessions' => $sessions,
                    'nearest_session' => $nearestSession,
                    'handed_over_count' => $handedOverToday,
                    'total_count' => $handedOverToday + $pendingPackedCount,
                ];
            });

        $activeCourierId = $request->integer('courier_id') ?: ($couriers->first()['id'] ?? null);
        $activeCourier = $couriers->firstWhere('id', $activeCourierId) ?? $couriers->first();
        $activeSession = $request->string('session')->toString()
            ?: ($activeCourier['nearest_session'] ?? '16:00');

        return Inertia::render('Warehouse/Handover/Mobile', [
            'couriers' => $couriers->values(),
            'activeCourier' => $activeCourier,
            'activeSession' => $activeSession,
        ]);
    }

    /**
     * Validasi scan nomor pesanan / resi (JSON).
     */
    public function validateScan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'max:100'],
            'courier_id' => ['nullable', 'integer', 'exists:couriers,id'],
            'session' => ['nullable', 'string'],
        ]);

        $result = $this->handoverService->validateScan(
            query: $validated['query'],
            courierId: isset($validated['courier_id']) ? (int) $validated['courier_id'] : null,
            session: $validated['session'] ?? null,
        );

        return response()->json($result);
    }

    /**
     * Proses massal Tandai Diterima Kurir (n).
     */
    public function store(BulkHandoverRequest $request): RedirectResponse
    {
        try {
            $result = $this->handoverService->processBulkHandover(
                orderIds: $request->validated('order_ids'),
                courierId: (int) $request->validated('courier_id'),
                pickupSession: $request->validated('pickup_session'),
                method: $request->validated('method'),
                manualReason: $request->validated('manual_reason'),
                userId: (int) $request->user()->id,
                ipAddress: $request->ip(),
            );

            return back()->with('success', "{$result['count']} paket berhasil ditandai Diterima Kurir.");
        } catch (Throwable $e) {
            return back()->withErrors(['handover' => $e->getMessage()]);
        }
    }

    /**
     * Menentukan sesi jemputan terdekat berdasarkan jam WIB saat ini.
     *
     * @param  array<int, string>  $sessions
     */
    private function resolveNearestSession(array $sessions, Carbon $nowWib): string
    {
        $sorted = collect($sessions)->sort()->values();
        $currentHm = $nowWib->format('H:i');

        foreach ($sorted as $session) {
            if ($session >= $currentHm) {
                return $session;
            }
        }

        return (string) ($sorted->last() ?? '16:00');
    }
}
