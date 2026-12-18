<?php

namespace App\Http\Controllers;

use App\Models\AvailabilityException;
use App\Services\ScheduleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** FR-09: delete an exception; the policy allows the owning employee or an administrator. */
class AvailabilityExceptionController extends Controller
{
    public function destroy(Request $request, AvailabilityException $exception, ScheduleService $schedule): RedirectResponse
    {
        $this->authorize('delete', $exception);
        $schedule->deleteException($request->user(), $exception);

        return back()->with('status', 'Unavailability removed.');
    }
}
