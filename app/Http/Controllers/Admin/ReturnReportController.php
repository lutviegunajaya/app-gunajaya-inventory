<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\ReturnReportService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReturnReportController extends Controller
{
    public function __construct(
        private ReturnReportService $returnReportService
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['start_date', 'end_date', 'store_id', 'platform']);
        $report = $this->returnReportService->getReportData($filters);

        return Inertia::render('Admin/Reports/ReturnReport', [
            'report' => $report,
            'stores' => Store::where('is_active', true)->orderBy('name')->get(['id', 'name', 'platform']),
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $filters = $request->only(['start_date', 'end_date', 'store_id', 'platform']);
        $report = $this->returnReportService->getReportData($filters);

        $filename = 'laporan-retur-'.$report['filters']['start_date'].'-sd-'.$report['filters']['end_date'].'.csv';

        return response()->streamDownload(function () use ($report) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['PER ALASAN RETUR']);
            fputcsv($handle, ['Alasan Retur', 'Order', 'Nilai Retur (Rp)', 'Ongkir Penjual (Rp)', 'Belum Diisi']);
            foreach ($report['by_reason'] as $row) {
                fputcsv($handle, [
                    $row['reason'],
                    $row['order_count'],
                    $row['return_value'],
                    $row['shipping_loss'],
                    $row['missing_shipping_count'],
                ]);
            }

            fputcsv($handle, []);
            fputcsv($handle, ['PER TOKO']);
            fputcsv($handle, ['Toko', 'Order', 'HPP (Rp)', 'Packing (Rp)', 'Ongkir (Rp)', 'Total Kerugian (Rp)']);
            foreach ($report['by_store'] as $row) {
                fputcsv($handle, [
                    $row['store_name'],
                    $row['order_count'],
                    $row['hpp_loss'],
                    $row['packing_loss'],
                    $row['shipping_loss'],
                    $row['total_loss'],
                ]);
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
