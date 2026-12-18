<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\AvailabilityExceptionRequest;
use App\Http\Requests\WeeklyAvailabilityRequest;
use App\Models\User;
use App\Models\WeeklyAvailability;
use App\Services\ScheduleService;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** FR-08, FR-09: administrators edit any employee's weekly hours and exceptions. */
class ScheduleController extends Controller
{
    public function __construct(private readonly ScheduleService $schedule) {}

    public function show(User $employee): View
    {
        abort_unless($employee->hasRole(Role::Employee), 404);

        return view('admin.employees.schedule', [
            'employee' => $employee,
            'weekly' => $employee->weeklyAvailabilities()->orderBy('weekday')->orderBy('start_time')->get(),
            'exceptions' => $employee->availabilityExceptions()
                ->where('exception_date', '>=', Format::today())
                ->orderBy('exception_date')->orderBy('start_time')
                ->get(),
        ]);
    }

    public function storeWeekly(WeeklyAvailabilityRequest $request, User $employee): RedirectResponse
    {
        abort_unless($employee->hasRole(Role::Employee), 404);
        $data = $request->validated();
        $this->schedule->addWeekly($request->user(), $employee, (int) $data['weekday'], $data['start_time'], $data['end_time']);

        return back()->with('status', 'Working interval added.');
    }

    public function updateWeekly(WeeklyAvailabilityRequest $request, WeeklyAvailability $block): RedirectResponse
    {
        $data = $request->validated();
        $this->schedule->updateWeekly($request->user(), $block, $data['start_time'], $data['end_time']);

        return back()->with('status', 'Working interval updated.');
    }

    public function destroyWeekly(WeeklyAvailability $block): RedirectResponse
    {
        $this->schedule->deleteWeekly(request()->user(), $block);

        return back()->with('status', 'Working interval removed.');
    }

    public function storeException(AvailabilityExceptionRequest $request, User $employee): RedirectResponse
    {
        abort_unless($employee->hasRole(Role::Employee), 404);
        $data = $request->validated();
        $this->schedule->addException($request->user(), $employee, $data['exception_date'], $data['start_time'], $data['end_time'], $data['reason'] ?? null);

        return back()->with('status', 'Unavailability added.');
    }
}
