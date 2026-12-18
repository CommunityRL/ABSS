<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Enums\Role;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use App\Notifications\BookingCancelled;
use App\Notifications\BookingConfirmed;
use App\Notifications\BookingRescheduled;
use App\Notifications\EmployeeBookingUpdate;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\Notifier;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Customer booking workflow (UC-01, UC-02). Business rules are delegated to the
 * services; this controller only validates input shape, authorizes and renders.
 * BusinessRuleException is turned into a redirect with a message in bootstrap/app.php.
 */
class BookingController extends Controller
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly BookingService $bookings,
        private readonly Notifier $notifier,
    ) {}

    /** FR-10: slot picker for a service, employee and local date. */
    public function availability(Request $request): View
    {
        $input = $request->validate([
            'service' => ['required', 'integer'],
            'employee' => ['nullable', 'integer'],
        ]);

        $service = Service::where('is_active', true)->findOrFail($input['service']);
        $employees = $service->employees()->where('is_active', true)->orderBy('name')->get();
        $employee = isset($input['employee']) ? $employees->firstWhere('id', $input['employee']) : null;
        $date = $this->requestedDate($request, Format::today());

        $slots = $employee && $this->availability->isBookable($employee, $service)
            ? $this->availability->availableStarts($employee, $service->duration_minutes, $this->localDate($date), CarbonImmutable::now('UTC'))
            : [];

        return view('bookings.availability', compact('service', 'employees', 'employee', 'date', 'slots'));
    }

    /** FR-11. The customer is always the logged-in user; any customer_id in the request is ignored (FR-26). */
    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'service_id' => ['required', 'integer'],
            'employee_id' => ['required', 'integer'],
            'starts_at' => ['required', 'date_format:Y-m-d H:i:s'],
            'customer_note' => ['nullable', 'string', 'max:500'],
        ]);

        $booking = $this->bookings->create(
            $request->user(),
            (int) $input['employee_id'],
            (int) $input['service_id'],
            CarbonImmutable::createFromFormat('Y-m-d H:i:s', $input['starts_at'], 'UTC'),
            $input['customer_note'] ?? null,
        );
        $this->notifier->send($request->user(), new BookingConfirmed($booking)); // CR-07, after commit
        $this->notifier->send($booking->employee, new EmployeeBookingUpdate($booking, EmployeeBookingUpdate::BOOKED)); // CR-13

        return redirect()->route('bookings.show', $booking)->with('status', "Booking #{$booking->id} is confirmed.");
    }

    /** FR-13: own bookings, upcoming first (ascending), then history (newest first). */
    public function index(Request $request): View
    {
        $now = CarbonImmutable::now('UTC');
        $own = Booking::where('customer_id', $request->user()->id)->with('employee', 'rating');

        return view('bookings.index', [
            'upcoming' => (clone $own)->where('starts_at_utc', '>=', $now)->orderBy('starts_at_utc')->get(),
            'past' => (clone $own)->where('starts_at_utc', '<', $now)->orderByDesc('starts_at_utc')->paginate(10),
        ]);
    }

    public function show(Booking $booking): View
    {
        $this->authorize('view', $booking);

        return view('bookings.show', ['booking' => $booking->load('customer', 'employee', 'rating')]);
    }

    /**
     * CR-09 (proposed): the booking as an iCalendar file (RFC 5545) to import into any calendar app.
     * A one-off download, not a sync: a later change needs a new download (same UID, so it replaces the old entry).
     */
    public function calendar(Booking $booking): Response
    {
        $this->authorize('view', $booking);
        $booking->load('employee');

        $text = fn (string $s) => str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], $s);
        $utc = fn (CarbonImmutable $t) => $t->utc()->format('Ymd\THis\Z');
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//'.$text(config('app.name')).'//Booking//EN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:booking-'.$booking->id.'@'.parse_url(config('app.url'), PHP_URL_HOST),
            'DTSTAMP:'.$utc(CarbonImmutable::now()),
            'DTSTART:'.$utc($booking->starts_at_utc),
            'DTEND:'.$utc($booking->ends_at_utc),
            'SUMMARY:'.$text($booking->service_name_snapshot.' with '.$booking->employee->name),
            'DESCRIPTION:'.$text('Booking #'.$booking->id.'. Details and changes: '.route('bookings.show', $booking)),
            'STATUS:'.($booking->status === BookingStatus::Cancelled ? 'CANCELLED' : 'CONFIRMED'),
            'END:VEVENT',
            'END:VCALENDAR',
        ];
        // RFC 5545 3.1: lines longer than 75 octets are folded (CRLF + space), without splitting a UTF-8 character.
        $fold = function (string $line): string {
            $parts = [];
            while (strlen($line) > 75) {
                $parts[] = $chunk = mb_strcut($line, 0, 75, 'UTF-8');
                $line = ' '.substr($line, strlen($chunk));
            }

            return implode("\r\n", [...$parts, $line]);
        };

        return response(implode("\r\n", array_map($fold, $lines))."\r\n", 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="booking-'.$booking->id.'.ics"',
        ]);
    }

    /** FR-14 (customers) and conflict resolution by administrators. */
    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        $this->authorize('cancel', $booking);
        $booking = $this->bookings->cancel($request->user(), $booking);
        // CR-07: a receipt for the customer, or a notice if staff cancelled it for them.
        $this->notifier->send($booking->customer, new BookingCancelled($booking, $request->user()->is($booking->customer)));
        $this->notifier->send($booking->employee, new EmployeeBookingUpdate($booking, EmployeeBookingUpdate::CANCELLED)); // CR-13

        return redirect()->route('bookings.show', $booking)->with('status', "Booking #{$booking->id} was cancelled.");
    }

    /** FR-15: slot picker for a new time with the same employee and booked duration. */
    public function editReschedule(Request $request, Booking $booking): View|RedirectResponse
    {
        $this->authorize('reschedule', $booking);
        // Don't offer times that the submit would refuse anyway (BR-09).
        $isAdmin = $request->user()->hasRole(Role::Admin);
        if ($booking->status !== BookingStatus::Confirmed || (! $isAdmin && $booking->customerDeadlinePassed())) {
            return redirect()->route('bookings.show', $booking)
                ->with('error', 'This booking can no longer be rescheduled online.');
        }
        $date = $this->requestedDate($request, Format::local($booking->starts_at_utc, 'Y-m-d'));

        $slots = $this->availability->availableStarts(
            $booking->employee,
            $booking->duration_minutes_snapshot,
            $this->localDate($date),
            CarbonImmutable::now('UTC'),
            $booking->id,
        );

        return view('bookings.reschedule', compact('booking', 'date', 'slots'));
    }

    public function reschedule(Request $request, Booking $booking): RedirectResponse
    {
        $this->authorize('reschedule', $booking);
        $input = $request->validate(['starts_at' => ['required', 'date_format:Y-m-d H:i:s']]);
        $previousStart = $booking->starts_at_utc;

        $booking = $this->bookings->reschedule(
            $request->user(),
            $booking,
            CarbonImmutable::createFromFormat('Y-m-d H:i:s', $input['starts_at'], 'UTC'),
        );

        $this->notifier->send($booking->customer, new BookingRescheduled($booking, $previousStart)); // CR-07, also when an admin moved it
        $this->notifier->send($booking->employee, new EmployeeBookingUpdate($booking, EmployeeBookingUpdate::MOVED, $previousStart)); // CR-13

        return redirect()->route('bookings.show', $booking)->with('status', "Booking #{$booking->id} was rescheduled.");
    }

    private function localDate(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, config('booking.timezone'));
    }

    /** The ?date= of a slot page; a malformed or impossible date (e.g. 2027-02-31) falls back to $default. */
    private function requestedDate(Request $request, string $default): string
    {
        $date = $request->query('date');
        if (! is_string($date) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            return $default;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $date : $default; // Carbon would roll 02-31 into March
    }
}
