<?php

namespace App\Http\Controllers;

use App\Http\Requests\Report\DashboardFilterRequest;
use App\Services\DashboardService;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        protected DashboardService $dashboardService,
    ) {}

    public function index(DashboardFilterRequest $request): Response
    {
        $user = $request->user();
        $refresh = $request->boolean('refresh');

        if ($user->isAdmin()) {
            return Inertia::render(
                'Admin/Dashboard',
                $this->dashboardService->getAdminDashboard($request->validated(), $refresh),
            );
        }

        if ($user->isCs()) {
            return Inertia::render(
                'CS/Dashboard',
                $this->dashboardService->getCsDashboard($user, $refresh),
            );
        }

        if ($user->isGudang()) {
            return Inertia::render(
                'Warehouse/Dashboard',
                $this->dashboardService->getWarehouseDashboard($refresh),
            );
        }

        // Operator Iklan (Layar 34 akan dibangun di Fase 2)
        return Inertia::render('dashboard');
    }

    public function export(DashboardFilterRequest $request): HttpResponse
    {
        $user = $request->user();
        abort_unless($user->isAdmin(), 403);

        $validated = $request->validated();
        $format = $validated['format'] ?? 'xlsx';
        $file = $this->dashboardService->exportAdminSummary($validated, $format, $user);

        return response($file['content'], 200, [
            'Content-Type' => $file['content_type'],
            'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
        ]);
    }
}
