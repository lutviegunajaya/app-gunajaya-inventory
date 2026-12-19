<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CancelHandoverRequest;
use App\Models\Courier;
use App\Models\HandoverLog;
use App\Models\User;
use App\Services\HandoverService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class HandoverHistoryController extends Controller
{
    public function __construct(
        private readonly HandoverService $handoverService,
    ) {}

    /**
     * Layar 46 — Riwayat Serah Terima & Pembatalan (Admin).
     */
    public function index(Request $request): Response
    {
        $date = $request->string('date')->toString() ?: Carbon::now('Asia/Jakarta')->toDateString();
        $courierId = $request->integer('courier_id') ?: null;
        $session = $request->string('session')->toString() ?: null;
        $userId = $request->integer('user_id') ?: null;
        $method = $request->string('method')->toString() ?: null;
        $search = trim($request->string('search')->toString());

        $query = HandoverLog::query()
            ->with([
                'order:id,no_pesanan,no_resi,store_id,status_pesanan,status_gudang',
                'order.store:id,name',
                'courier:id,official_name',
                'user:id,name',
                'canceller:id,name',
            ])
            ->whereDate('handover_date', $date);

        if ($courierId) {
            $query->where('courier_id', $courierId);
        }
        if ($session) {
            $query->where('pickup_session', $session);
        }
        if ($userId) {
            $query->where('user_id', $userId);
        }
        if ($method) {
            $query->where('method', $method);
        }
        if ($search !== '') {
            $query->whereHas('order', function ($q) use ($search) {
                $q->where('no_pesanan', 'like', "%{$search}%")
                    ->orWhere('no_resi', 'like', "%{$search}%");
            });
        }

        $logs = $query->orderByDesc('created_at')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (HandoverLog $log) => [
                'id' => $log->id,
                'time_wib' => $log->created_at?->setTimezone('Asia/Jakarta')->format('H.i'),
                'pickup_session' => str_replace(':', '.', $log->pickup_session),
                'courier_name' => $log->courier?->official_name ?? '-',
                'order_no' => $log->order?->no_pesanan ?? '-',
                'store_name' => $log->order?->store?->name ?? '-',
                'tracking_no' => $log->order?->no_resi ?? '-',
                'marketplace_status' => $log->order?->status_pesanan ?? '-',
                'user_name' => $log->user?->name ?? '-',
                'method' => $log->method,
                'manual_reason' => $log->manual_reason,
                'cancelled_at' => $log->cancelled_at?->setTimezone('Asia/Jakarta')->format('d M H.i'),
                'canceller_name' => $log->canceller?->name,
                'cancel_reason' => $log->cancel_reason,
                'can_cancel' => $log->cancelled_at === null
                    && ! in_array($log->order?->status_pesanan, ['pesanan_selesai', 'retur'], true),
            ]);

        $summaryBase = HandoverLog::query()->whereDate('handover_date', $date);
        $summary = [
            'handed_over_count' => (clone $summaryBase)->whereNull('cancelled_at')->count(),
            'manual_count' => (clone $summaryBase)->where('method', 'manual_force')->whereNull('cancelled_at')->count(),
            'cancelled_count' => (clone $summaryBase)->whereNotNull('cancelled_at')->count(),
        ];

        return Inertia::render('Admin/HandoverHistory/Index', [
            'logs' => $logs,
            'summary' => $summary,
            'filters' => [
                'date' => $date,
                'courier_id' => $courierId,
                'session' => $session,
                'user_id' => $userId,
                'method' => $method,
                'search' => $search,
            ],
            'couriers' => Courier::query()->orderBy('official_name')->get(['id', 'official_name']),
            'staff' => User::query()->whereIn('role', ['admin', 'gudang'])->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Ekspor CSV Riwayat Serah Terima sesuai filter aktif.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $date = $request->string('date')->toString() ?: Carbon::now('Asia/Jakarta')->toDateString();

        $rows = HandoverLog::query()
            ->with(['order:id,no_pesanan,no_resi', 'courier:id,official_name', 'user:id,name', 'canceller:id,name'])
            ->whereDate('handover_date', $date)
            ->when($request->integer('courier_id'), fn ($q, $v) => $q->where('courier_id', $v))
            ->when($request->string('session')->toString(), fn ($q, $v) => $q->where('pickup_session', $v))
            ->when($request->integer('user_id'), fn ($q, $v) => $q->where('user_id', $v))
            ->when($request->string('method')->toString(), fn ($q, $v) => $q->where('method', $v))
            ->orderByDesc('created_at')
            ->get();

        $filename = "riwayat-serah-terima-{$date}.csv";

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Jam (WIB)', 'Sesi', 'Kurir', 'No. Pesanan', 'Resi', 'Petugas', 'Cara', 'Alasan Manual', 'Status', 'Dibatalkan Oleh', 'Alasan Batal']);

            foreach ($rows as $log) {
                $cara = match ($log->method) {
                    'scan' => 'Scan',
                    'manual_type' => 'Ketik',
                    'manual_force' => 'Manual',
                    default => $log->method,
                };
                fputcsv($out, [
                    $log->created_at?->setTimezone('Asia/Jakarta')->format('H.i') ?? '-',
                    str_replace(':', '.', $log->pickup_session),
                    $log->courier?->official_name ?? '-',
                    $log->order?->no_pesanan ?? '-',
                    $log->order?->no_resi ?? '-',
                    $log->user?->name ?? '-',
                    $cara,
                    $log->manual_reason ?? '',
                    $log->cancelled_at ? 'Dibatalkan admin' : 'Diserahkan',
                    $log->canceller?->name ?? '',
                    $log->cancel_reason ?? '',
                ]);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Batalkan serah terima oleh Admin (alasan wajib).
     */
    public function cancel(CancelHandoverRequest $request, HandoverLog $handoverLog): RedirectResponse
    {
        try {
            $this->handoverService->cancelHandover(
                handoverLogId: $handoverLog->id,
                reason: $request->validated('reason'),
                adminId: (int) $request->user()->id,
                ipAddress: $request->ip(),
            );

            return back()->with('success', 'Serah terima berhasil dibatalkan. Stok dan status pesanan telah dikembalikan.');
        } catch (Throwable $e) {
            return back()->withErrors(['cancel' => $e->getMessage()]);
        }
    }
}
