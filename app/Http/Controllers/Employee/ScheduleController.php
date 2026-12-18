<?php

namespace App\Http\Controllers\Employee;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\AvailabilityExceptionRequest;
use App\Models\Booking;
use App\Services\ScheduleService;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The logged-in employee's own appointments and schedule. Every query is scoped to
 * $request->user(), so another employee's data is never loaded (FR-16, NFR-04).
 */
class ScheduleController extends Controller
{
    /** FR-16: own appointments for a local date range (default: the next 7 days). */
    public function bookings(Request $request): View
    {
        $input = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $timezone = config('booking.timezone');
        $from = $input['from'] ?? Format::today();
        $to = $input['to'] ?? CarbonImmutable::parse($from, $timezone)->addDays(6)->toDateString();

        $bookings = Booking::query()
            ->where('employee_id', $request->user()->id)
            ->where('starts_at_utc', '>=', CarbonImmutable::parse($from, $timezone)->utc())
            ->where('starts_at_utc', '<', CarbonImmutable::parse($to, $timezone)->addDay()->utc())
            ->with('customer')
            ->orderBy('starts_at_utc')
            ->get();

        // CR-10: own sessions that are over but not yet marked; customers can rate only after this.
        $toMark = Booking::query()
            ->where('employee_id', $request->user()->id)
            ->where('status', BookingStatus::Confirmed)
            ->where('ends_at_utc', '<=', CarbonImmutable::now('UTC'))
            ->with('customer')
            ->orderBy('starts_at_utc')
            ->limit(20) // oldest first; the rest appear as these are marked
            ->get();

        // CR-10: the employee's own average and latest comments (customers' names are not shown here).
        $ratings = $request->user()->ratingsReceived();
        $rating = ['average' => (clone $ratings)->avg('stars'), 'count' => (clone $ratings)->count()];
        $comments = (clone $ratings)->whereNotNull('comment')->latest('id')->limit(5)->get(['stars', 'comment', 'created_at']);

        return view('employee.bookings', compact('bookings', 'from', 'to', 'toMark', 'rating', 'comments'));
    }

    /** Own weekly hours (read-only; administrators edit them) and own exceptions. */
    public function schedule(Request $request): View
    {
        $employee = $request->user();

        return view('employee.schedule', [
            'weekly' => $employee->weeklyAvailabilities()->orderBy('weekday')->orderBy('start_time')->get(),
            'exceptions' => $employee->availabilityExceptions()
                ->where('exception_date', '>=', Format::today())
                ->orderBy('exception_date')->orderBy('start_time')
                ->get(),
        ]);
    }

    /** FR-09: the employee id is always the logged-in user, never a form field. */
    public function storeException(AvailabilityExceptionRequest $request, ScheduleService $schedule): RedirectResponse
    {
        $data = $request->validated();
        $schedule->addException($request->user(), $request->user(), $data['exception_date'], $data['start_time'], $data['end_time'], $data['reason'] ?? null);

        return back()->with('status', 'Unavailability added.');
    }
}
