<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ServiceRequest;
use App\Models\Service;
use App\Services\AuditLogger;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** FR-04: create, edit, activate and deactivate services. Services are never deleted (BR-15). */
class ServiceController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.services.index', ['services' => Service::withCount('employees')->orderBy('name')->get()]);
    }

    public function create(): View
    {
        return view('admin.services.form', ['service' => new Service(['is_active' => true])]);
    }

    public function store(ServiceRequest $request): RedirectResponse
    {
        $service = Service::create($this->attributes($request));
        $this->audit->log($request->user(), 'SERVICE_CREATED', $service, $service->only('name', 'duration_minutes', 'price_cents'));

        return redirect()->route('admin.services.index')->with('status', "Service \"{$service->name}\" created.");
    }

    public function edit(Service $service): View
    {
        return view('admin.services.form', compact('service'));
    }

    /** Existing bookings keep their snapshots, so editing price/duration never rewrites history (FR-21). */
    public function update(ServiceRequest $request, Service $service): RedirectResponse
    {
        $service->update($this->attributes($request));
        $this->audit->log($request->user(), 'SERVICE_UPDATED', $service, ['changes' => array_keys($service->getChanges())]);

        return redirect()->route('admin.services.index')->with('status', "Service \"{$service->name}\" updated.");
    }

    private function attributes(ServiceRequest $request): array
    {
        $data = $request->validated();

        return [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'duration_minutes' => (int) $data['duration_minutes'],
            'price_cents' => Format::euroToCents($data['price']),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
