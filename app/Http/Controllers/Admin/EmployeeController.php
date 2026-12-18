<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\EmployeeRequest;
use App\Models\Service;
use App\Models\User;
use App\Services\StaffService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** FR-05, FR-24: employee accounts and their service assignments. */
class EmployeeController extends Controller
{
    public function __construct(private readonly StaffService $staff) {}

    public function index(): View
    {
        return view('admin.employees.index', [
            'employees' => User::where('role', Role::Employee)->with('services')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.employees.form', ['employee' => null, 'services' => $this->services()]);
    }

    public function store(EmployeeRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $employee = $this->staff->createEmployee($request->user(), $data['name'], $data['email'], $data['password'], $data['services'] ?? []);

        return redirect()->route('admin.employees.schedule', $employee)
            ->with('status', "Employee {$employee->name} created. Now add their working hours.");
    }

    public function edit(User $employee): View
    {
        $this->ensureEmployee($employee);

        return view('admin.employees.form', ['employee' => $employee->load('services'), 'services' => $this->services()]);
    }

    public function update(EmployeeRequest $request, User $employee): RedirectResponse
    {
        $this->ensureEmployee($employee);
        $data = $request->validated();

        $this->staff->updateEmployee($request->user(), $employee, $data['name'], $data['email'], $data['services'] ?? [], $request->boolean('is_active'));

        return redirect()->route('admin.employees.index')->with('status', "Employee {$data['name']} updated.");
    }

    /** Route-model binding resolves any user id; only employee accounts are managed here. */
    private function ensureEmployee(User $user): void
    {
        abort_unless($user->hasRole(Role::Employee), 404);
    }

    private function services()
    {
        return Service::orderBy('name')->get();
    }
}
