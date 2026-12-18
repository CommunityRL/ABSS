<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

/** Administrator start page: today's appointments and past bookings still waiting for an outcome (FR-17, FR-18). */
class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $now = CarbonImmutable::now('UTC');
        $dayStart = CarbonImmutable::now(config('booking.timezone'))->startOfDay();

        $awaiting = Booking::where('status', BookingStatus::Confirmed)->where('ends_at_utc', '<=', $now);

        return view('admin.dashboard', [
            'today' => Booking::with(['employee', 'customer'])
                ->where('starts_at_utc', '>=', $dayStart->utc())
                ->where('starts_at_utc', '<', $dayStart->addDay()->utc())
                ->orderBy('starts_at_utc')
                ->get(),
            'awaitingCount' => (clone $awaiting)->count(),
            'awaiting' => $awaiting->with(['employee', 'customer'])->orderBy('starts_at_utc')->limit(10)->get(),
            'upcomingWeek' => Booking::where('status', BookingStatus::Confirmed)
                ->where('starts_at_utc', '>=', $now)
                ->where('starts_at_utc', '<', $dayStart->addDays(7)->utc())
                ->count(),
        ]);
    }
}
