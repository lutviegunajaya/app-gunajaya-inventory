<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCourierRequest;
use App\Http\Requests\Admin\UpdateCourierRequest;
use App\Models\Courier;
use App\Services\CourierService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CourierController extends Controller
{
    public function __construct(
        protected CourierService $courierService,
    ) {}

    public function index(): Response
    {
        $couriers = Courier::query()
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->get()
            ->map(fn (Courier $c) => [
                'id' => $c->id,
                'official_name' => $c->official_name,
                'aliases' => $c->aliases ?? [],
                'pickup_sessions' => $c->pickup_sessions ?? [],
                'ready_before_minutes' => $c->ready_before_minutes,
                'is_active' => $c->is_active,
            ]);

        return Inertia::render('Admin/Couriers/Index', [
            'couriers' => $couriers,
        ]);
    }

    public function store(StoreCourierRequest $request): RedirectResponse
    {
        $this->courierService->createCourier($request->validated(), $request->user()->id);

        return back()->with('success', 'Kurir berhasil ditambahkan.');
    }

    public function update(UpdateCourierRequest $request, Courier $courier): RedirectResponse
    {
        $this->courierService->updateCourier($courier, $request->validated(), $request->user()->id);

        return back()->with('success', "Data kurir {$courier->official_name} berhasil diperbarui.");
    }

    public function toggleActive(Request $request, Courier $courier): RedirectResponse
    {
        $updated = $this->courierService->toggleActive($courier, $request->user()->id);

        return back()->with(
            'success',
            $updated->is_active ? "Kurir {$updated->official_name} diaktifkan." : "Kurir {$updated->official_name} dinonaktifkan."
        );
    }
}
