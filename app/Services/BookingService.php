<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\Role;
use App\Exceptions\BusinessRuleException;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * All booking mutations (ALG-02, ALG-03, FR-11/12/14/15/18).
 *
 * LOCKING CONVENTION: every operation that can change an employee's calendar first
 * locks that employee's users row (SELECT ... FOR UPDATE), then the booking row if
 * one is involved. Concurrent operations on the same employee therefore run one
 * after another, and each re-checks availability against committed state. The
 * fixed order employee -> booking avoids lock-order deadlocks; the remaining
 * InnoDB deadlocks are retried by DB::transaction (3 attempts).
 */
class BookingService
{
    private const ATTEMPTS = 3;

    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly AuditLogger $audit,
    ) {}

    /** ALG-02. Customer identity, price and duration never come from the request (BR-11, FR-26). */
    public function create(User $customer, int $employeeId, int $serviceId, CarbonImmutable $startUtc, ?string $note = null, ?User $actor = null): Booking
    {
        if (! $customer->hasRole(Role::Customer)) {
            throw new BusinessRuleException('Only customer accounts can book appointments.');
        }

        return DB::transaction(function () use ($customer, $employeeId, $serviceId, $startUtc, $note, $actor) {
            $employee = $this->lockEmployee($employeeId);
            $service = Service::find($serviceId);

            if (! $employee || ! $service || ! $this->availability->isBookable($employee, $service)) {
                throw new BusinessRuleException('This employee does not currently offer this service.');
            }

            $this->assertSlotAvailable($employee, $service->duration_minutes, $startUtc);

            // CR-11: same lock as customer deactivation, so a booking cannot slip in while it is checked.
            if (! User::whereKey($customer->id)->where('is_active', true)->lockForUpdate()->exists()) {
                throw new BusinessRuleException('This account has been deactivated.');
            }

            $booking = new Booking;
            $booking->customer_id = $customer->id;
            $booking->employee_id = $employee->id;
            $booking->service_id = $service->id;
            $booking->starts_at_utc = $startUtc->utc();
            // End is derived on the server from the service duration (SDD 7.4).
            $booking->ends_at_utc = $startUtc->utc()->addMinutes($service->duration_minutes);
            $booking->status = BookingStatus::Confirmed;
            // FR-21: copy what was booked, so later catalog edits do not rewrite history.
            $booking->service_name_snapshot = $service->name;
            $booking->duration_minutes_snapshot = $service->duration_minutes;
            $booking->price_cents_snapshot = $service->price_cents;
            $booking->customer_note = $note;
            $booking->save();

            // The actor is an administrator when booking on a customer's behalf (CR-12).
            $this->audit->log($actor ?? $customer, 'BOOKING_CREATED', $booking, [
                'customer_id' => $customer->id,
                'employee_id' => $employee->id,
                'service_id' => $service->id,
                'starts_at_utc' => $booking->starts_at_utc->toIso8601String(),
            ]);

            return $booking;
        }, self::ATTEMPTS);
    }

    /**
     * ALG-03 cancel. Customers: own booking, at least 24 h ahead (BR-08).
     * Administrators: any confirmed booking, no deadline (used to resolve conflicts, FR-22..24).
     */
    public function cancel(User $actor, Booking $booking): Booking
    {
        return DB::transaction(function () use ($actor, $booking) {
            $this->lockEmployee($booking->employee_id);
            $booking = $this->lockBooking($booking->id);

            $this->assertCustomerMayChange($actor, $booking);

            $booking->status = BookingStatus::Cancelled;
            $booking->cancelled_at_utc = CarbonImmutable::now('UTC');
            $booking->save();

            $this->audit->log($actor, 'BOOKING_CANCELLED', $booking);

            return $booking;
        }, self::ATTEMPTS);
    }

    /**
     * ALG-03 reschedule: same booking id, same employee, new start.
     * Uses the booked duration snapshot, not the current catalog duration.
     */
    public function reschedule(User $actor, Booking $booking, CarbonImmutable $newStartUtc): Booking
    {
        return DB::transaction(function () use ($actor, $booking, $newStartUtc) {
            $employee = $this->lockEmployee($booking->employee_id);
            $booking = $this->lockBooking($booking->id);

            // The owning customer (within the deadline), or an administrator at any time (CR-12).
            if (! $actor->hasRole(Role::Customer) && ! $actor->hasRole(Role::Admin)) {
                throw new AuthorizationException;
            }
            $this->assertCustomerMayChange($actor, $booking);

            if (! $employee->is_active) {
                throw new BusinessRuleException('This employee no longer accepts bookings. Please cancel instead.');
            }

            // The booking's own interval is ignored, so moving it by 15 minutes is possible.
            $this->assertSlotAvailable($employee, $booking->duration_minutes_snapshot, $newStartUtc, $booking->id);

            $previousStart = $booking->starts_at_utc;
            $booking->starts_at_utc = $newStartUtc->utc();
            $booking->ends_at_utc = $newStartUtc->utc()->addMinutes($booking->duration_minutes_snapshot);
            $booking->reminder_sent_at_utc = null; // CR-07: remind again for the new time
            $booking->save();

            $this->audit->log($actor, 'BOOKING_RESCHEDULED', $booking, [
                'from_utc' => $previousStart->toIso8601String(),
                'to_utc' => $booking->starts_at_utc->toIso8601String(),
            ]);

            return $booking;
        }, self::ATTEMPTS);
    }

    /** FR-18 / BR-10: only a past confirmed booking can become completed or no_show. */
    public function recordOutcome(User $actor, Booking $booking, BookingStatus $outcome): Booking
    {
        if (! in_array($outcome, [BookingStatus::Completed, BookingStatus::NoShow], true)) {
            throw new BusinessRuleException('An outcome must be completed or no-show.');
        }

        return DB::transaction(function () use ($actor, $booking, $outcome) {
            // A past booking cannot affect future availability, so the booking lock alone is enough.
            $booking = $this->lockBooking($booking->id);

            // Same rule as BookingPolicy::recordOutcome, kept here too so a future caller (job, API) cannot skip it.
            if (! $actor->hasRole(Role::Admin) && ! ($actor->hasRole(Role::Employee) && $booking->employee_id === $actor->id)) {
                throw new AuthorizationException;
            }
            if ($booking->status !== BookingStatus::Confirmed) {
                throw new BusinessRuleException('Only confirmed bookings can be given an outcome.');
            }
            if ($booking->starts_at_utc->isAfter(CarbonImmutable::now('UTC'))) {
                throw new BusinessRuleException('An outcome can only be recorded after the appointment has started.');
            }
            // CR-10: the employee marks their own session when it is over; then the customer may rate it.
            if (! $actor->hasRole(Role::Admin) && $booking->ends_at_utc->isAfter(CarbonImmutable::now('UTC'))) {
                throw new BusinessRuleException('You can mark this appointment once it has ended, at '.Format::local($booking->ends_at_utc, 'H:i').'.');
            }

            $booking->status = $outcome;
            $booking->save();

            $this->audit->log($actor, 'BOOKING_STATUS_CHANGED', $booking, ['status' => $outcome->value]);

            return $booking;
        }, self::ATTEMPTS);
    }

    /** BR-08, BR-09, ownership. Administrators bypass ownership and the deadline. */
    private function assertCustomerMayChange(User $actor, Booking $booking): void
    {
        if ($booking->status !== BookingStatus::Confirmed) {
            throw new BusinessRuleException('Only confirmed bookings can be changed.');
        }
        if ($actor->hasRole(Role::Admin)) {
            return;
        }
        if ($booking->customer_id !== $actor->id) {
            throw new AuthorizationException;
        }

        if ($booking->customerDeadlinePassed()) {
            throw new BusinessRuleException(sprintf(
                'Bookings can only be cancelled or rescheduled at least %d hours before the start.',
                config('booking.change_deadline_hours'),
            ));
        }
    }

    /**
     * Re-runs ALG-01 against the locked calendar. This covers lead time, horizon, working
     * blocks, exceptions and the overlap test against every confirmed booking of the employee.
     */
    private function assertSlotAvailable(User $employee, int $durationMinutes, CarbonImmutable $startUtc, ?int $ignoreBookingId = null): void
    {
        $slots = $this->availability->availableStarts($employee, $durationMinutes, $startUtc, CarbonImmutable::now('UTC'), $ignoreBookingId);

        foreach ($slots as $slot) {
            if ($slot->equalTo($startUtc)) {
                return;
            }
        }

        throw new BusinessRuleException('This slot is no longer available. Please choose another time.');
    }

    private function lockEmployee(int $employeeId): ?User
    {
        return User::whereKey($employeeId)->lockForUpdate()->first();
    }

    private function lockBooking(int $bookingId): Booking
    {
        return Booking::whereKey($bookingId)->lockForUpdate()->firstOrFail();
    }
}
