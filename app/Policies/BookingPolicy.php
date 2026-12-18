<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Booking;
use App\Models\User;

/**
 * Record-level access to bookings (FR-03, FR-26, NFR-04). Time rules such as the
 * 24-hour deadline are business rules and live in BookingService, not here.
 */
class BookingPolicy
{
    /** Owning customer, assigned employee or administrator only. */
    public function view(User $user, Booking $booking): bool
    {
        return $user->hasRole(Role::Admin)
            || $booking->customer_id === $user->id
            || $booking->employee_id === $user->id;
    }

    public function cancel(User $user, Booking $booking): bool
    {
        return $user->hasRole(Role::Admin)
            || ($user->hasRole(Role::Customer) && $booking->customer_id === $user->id);
    }

    /** The owning customer, or (CR-12) an administrator. */
    public function reschedule(User $user, Booking $booking): bool
    {
        return $user->hasRole(Role::Admin)
            || ($user->hasRole(Role::Customer) && $booking->customer_id === $user->id);
    }

    /** CR-10: only the customer who had the appointment. Status rules are in RatingService. */
    public function rate(User $user, Booking $booking): bool
    {
        return $user->hasRole(Role::Customer) && $booking->customer_id === $user->id;
    }

    /** Administrators, or (CR-10) the employee who gave the appointment. */
    public function recordOutcome(User $user, Booking $booking): bool
    {
        return $user->hasRole(Role::Admin)
            || ($user->hasRole(Role::Employee) && $booking->employee_id === $user->id);
    }
}
