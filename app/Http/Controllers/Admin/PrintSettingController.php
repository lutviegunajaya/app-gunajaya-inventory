<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePrintSettingRequest;
use App\Http\Requests\Admin\UpdatePrintSettingRequest;
use App\Models\PrintSetting;
use App\Services\PrintSettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PrintSettingController extends Controller
{
    public function __construct(
        protected PrintSettingService $printSettingService,
    ) {}

    public function index(): Response
    {
        $printers = PrintSetting::query()
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->get();

        return Inertia::render('Admin/PrintSettings/Index', [
            'printers' => $printers,
        ]);
    }

    public function store(StorePrintSettingRequest $request): RedirectResponse
    {
        $this->printSettingService->create($request->validated(), $request->user()->id);

        return back()->with('success', 'Pengaturan printer berhasil ditambahkan.');
    }

    public function update(UpdatePrintSettingRequest $request, PrintSetting $printSetting): RedirectResponse
    {
        $this->printSettingService->update($printSetting, $request->validated(), $request->user()->id);

        return back()->with('success', 'Pengaturan printer berhasil diperbarui.');
    }

    public function toggleActive(Request $request, PrintSetting $printSetting): RedirectResponse
    {
        $updated = $this->printSettingService->toggleActive($printSetting, $request->user()->id);

        return back()->with(
            'success',
            $updated->is_active ? 'Printer diaktifkan.' : 'Printer dinonaktifkan.'
        );
    }

    public function testPrint(PrintSetting $printSetting): RedirectResponse
    {
        if ($printSetting->status === 'offline') {
            return back()->with('error', "Printer {$printSetting->printer_name} sedang offline. Gunakan cadangan PDF atau periksa koneksi.");
        }

        return back()->with('success', "Cetak tes dikirim ke {$printSetting->printer_name} ({$printSetting->paper_size}).");
    }
}
