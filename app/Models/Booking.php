<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Carbon\CarbonImmutable;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An appointment occupying the half-open UTC interval [starts_at_utc, ends_at_utc).
 *
 * Nothing is mass-assignable: customer, employee, times, status and snapshots are
 * always set explicitly from server-side state by the booking service (BR-11, FR-26).
 */
class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'starts_at_utc' => 'immutable_datetime',
            'ends_at_utc' => 'immutable_datetime',
            'cancelled_at_utc' => 'immutable_datetime',
            'reminder_sent_at_utc' => 'immutable_datetime',
            'status' => BookingStatus::class,
            'duration_minutes_snapshot' => 'integer',
            'price_cents_snapshot' => 'integer',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** CR-10: the customer's rating, if they gave one. */
    public function rating(): HasOne
    {
        return $this->hasOne(Rating::class);
    }

    /** BR-08/BR-09: customers may cancel or reschedule only until this many hours before the start. */
    public function customerDeadlinePassed(): bool
    {
        return $this->starts_at_utc->lt(CarbonImmutable::now('UTC')->addHours(config('booking.change_deadline_hours')));
    }
}
