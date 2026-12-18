<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Booking;
use App\Models\Rating;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** CR-10 (proposed): customers rate employees, but only for appointments they actually had. */
class RatingService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Ownership is checked by BookingPolicy::rate; the rules about the booking itself are checked here. */
    public function rate(User $customer, Booking $booking, int $stars, ?string $comment): Rating
    {
        try {
            return DB::transaction(function () use ($customer, $booking, $stars, $comment) {
                // Customer first, then booking: the same lock order as CustomerAccountService::anonymise, so a
                // rating cannot be written back after the account's free text has been erased.
                $customer = User::whereKey($customer->id)->lockForUpdate()->firstOrFail();
                if (! $customer->is_active || $customer->anonymised_at) {
                    throw new BusinessRuleException('This account can no longer rate appointments.');
                }
                $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

                if ($booking->customer_id !== $customer->id) {
                    throw new BusinessRuleException('You can only rate your own appointments.');
                }
                // "Completed" is recorded by an administrator after the visit, so it proves the customer had it.
                if ($booking->status !== BookingStatus::Completed) {
                    throw new BusinessRuleException('You can rate an appointment once it has been marked as completed.');
                }
                if (Rating::where('booking_id', $booking->id)->exists()) {
                    throw new BusinessRuleException('You have already rated this appointment.');
                }

                $rating = new Rating;
                $rating->booking_id = $booking->id;
                $rating->customer_id = $customer->id;
                $rating->employee_id = $booking->employee_id;
                $rating->service_id = $booking->service_id;
                $rating->stars = $stars;
                $rating->comment = $comment;
                $rating->save();

                $this->audit->log($customer, 'RATING_CREATED', $rating, ['booking_id' => $booking->id, 'stars' => $stars]);

                return $rating;
            });
        } catch (UniqueConstraintViolationException) {
            // Two submits at once: the unique booking_id lets only one through.
            throw new BusinessRuleException('You have already rated this appointment.');
        }
    }
}
