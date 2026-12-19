<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\FinancialAuditFilterRequest;
use App\Services\ReportService;
use Illuminate\Http\Response as HttpResponse;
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
            $this->reportService->getAdminFinancialAuditReport($request->validated()),
        );
    }

    public function export(FinancialAuditFilterRequest $request): HttpResponse
    {
        $validated = $request->validated();
        $format = $validated['format'] ?? 'xlsx';
        $file = $this->reportService->exportAdminFinancialReport($validated, $format, $request->user());

        return response($file['content'], 200, [
            'Content-Type' => $file['content_type'],
            'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
        ]);
    }
}
