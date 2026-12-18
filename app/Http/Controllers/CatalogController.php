<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Service;
use Illuminate\View\View;

/** FR-06: public catalog of active services and their eligible employees. */
class CatalogController extends Controller
{
    public function index(): View
    {
        return view('catalog.index', [
            'services' => Service::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function show(Service $service): View
    {
        abort_unless($service->is_active, 404);

        return view('catalog.show', [
            'service' => $service,
            'employees' => $service->employees()
                ->where('is_active', true)
                ->where('role', Role::Employee)
                ->withCount('ratingsReceived')->withAvg('ratingsReceived', 'stars')
                ->orderBy('name')
                ->get(),
        ]);
    }
}
