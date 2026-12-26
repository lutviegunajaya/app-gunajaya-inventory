<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\FinancialAuditFilterRequest;
use App\Jobs\ExportFinancialReportJob;
use App\Models\DataTransfer;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class FinancialReportController extends Controller
{
    public function __construct(
        protected ReportService $reportService,
    ) {}

    /**
     * Layar 20 — Laporan Keuangan dan Audit (Admin).
     */
    public function index(FinancialAuditFilterRequest $request): Response
    {
        return Inertia::render(
            'Admin/Reports/FinancialAudit',
            $this->reportService->getAdminFinancialAuditReport(
                $request->validated(),
                $request->boolean('refresh'),
            ),
        );
    }

    public function export(FinancialAuditFilterRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $format = $validated['format'] ?? 'xlsx';

        $transfer = DataTransfer::query()->create([
            'user_id' => $request->user()->id,
            'type' => DataTransfer::TYPE_REPORT_EXPORT,
            'status' => DataTransfer::STATUS_PENDING,
            'meta' => [
                'format' => $format,
            ],
        ]);

        ExportFinancialReportJob::dispatch($transfer->id, $validated, $format);

        return response()->json([
            'data_transfer_id' => $transfer->id,
            'status' => $transfer->status,
        ], 202);
    }
}
