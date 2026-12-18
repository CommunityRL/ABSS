<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use App\Notifications\RateYourVisit;
use App\Services\BookingService;
use App\Services\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** FR-17 search/filter all bookings; FR-18 record outcomes of past bookings. */
class BookingController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'employee' => ['nullable', 'integer'],
            'service' => ['nullable', 'integer'],
            'customer' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::enum(BookingStatus::class)],
        ]);
        $timezone = config('booking.timezone');

        $bookings = Booking::query()
            ->with('customer', 'employee')
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('starts_at_utc', '>=', CarbonImmutable::parse($from, $timezone)->utc()))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('starts_at_utc', '<', CarbonImmutable::parse($to, $timezone)->addDay()->utc()))
            ->when($filters['employee'] ?? null, fn ($q, $id) => $q->where('employee_id', $id))
            ->when($filters['service'] ?? null, fn ($q, $id) => $q->where('service_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            // Customer search by name or email; bound as a parameter, so no SQL injection.
            ->when($filters['customer'] ?? null, fn ($q, $term) => $q->whereHas('customer', fn ($c) => $c
                ->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")))
            ->orderByDesc('starts_at_utc')
            ->paginate(25)
            ->withQueryString();

        return view('admin.bookings.index', [
            'bookings' => $bookings,
            'filters' => $filters,
            'employees' => User::where('role', Role::Employee)->orderBy('name')->get(),
            'services' => Service::orderBy('name')->get(),
        ]);
    }

    /** Used by administrators and (CR-10) by the employee who gave the appointment; BookingPolicy decides. */
    public function recordOutcome(Request $request, Booking $booking, BookingService $bookings, Notifier $notifier): RedirectResponse
    {
        $this->authorize('recordOutcome', $booking);
        $input = $request->validate([
            'status' => ['required', Rule::in([BookingStatus::Completed->value, BookingStatus::NoShow->value])],
        ]);

        $booking = $bookings->recordOutcome($request->user(), $booking, BookingStatus::from($input['status']));
        if ($booking->status === BookingStatus::Completed) {
            $notifier->send($booking->customer, new RateYourVisit($booking)); // CR-10
        }

        return back()->with('status', "Booking #{$booking->id} marked as ".str_replace('_', '-', $input['status']).'.');
    }
}
