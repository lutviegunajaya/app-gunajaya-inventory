<?php

namespace App\Http\Controllers\CS;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\StoreReportFilterRequest;
use App\Services\ReportService;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class StoreReportController extends Controller
{
    public function __construct(
        protected ReportService $reportService,
    ) {}

    /**
     * Layar 19 — Laporan Toko CS.
     */
    public function index(StoreReportFilterRequest $request): Response
    {
        return Inertia::render(
            'CS/StoreReport',
            $this->reportService->getCsStoreReport($request->user(), $request->validated()),
        );
    }

    public function export(StoreReportFilterRequest $request): HttpResponse
    {
        $validated = $request->validated();
        $format = $validated['format'] ?? 'xlsx';
        $file = $this->reportService->exportCsStoreReport($request->user(), $validated, $format);

        return response($file['content'], 200, [
            'Content-Type' => $file['content_type'],
            'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
        ]);
    }
}
