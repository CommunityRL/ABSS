<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\Role;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use App\Support\TimeWindow;
use Carbon\CarbonImmutable;

/**
 * ALG-01: computes reservable start times for one employee on one local date (FR-10).
 *
 * The returned list is informational only; it reserves nothing. BookingService
 * recomputes it under the employee lock before writing (SDD 6.4).
 */
class AvailabilityService
{
    /** BR-04: active employee, active service, and an explicit assignment between them. */
    public function isBookable(User $employee, Service $service): bool
    {
        return $employee->is_active
            && $employee->hasRole(Role::Employee)
            && $service->is_active
            && $employee->services()->whereKey($service->id)->exists();
    }

    /**
     * Loads the employee's calendar for the local day containing $day and delegates to generate().
     *
     * @param  CarbonImmutable  $day  any instant or date on the wanted local day
     * @param  int|null  $ignoreBookingId  booking being rescheduled; its own interval must not block it
     * @return list<CarbonImmutable> UTC start instants, ascending
     */
    public function availableStarts(User $employee, int $durationMinutes, CarbonImmutable $day, CarbonImmutable $nowUtc, ?int $ignoreBookingId = null): array
    {
        $localDate = $day->setTimezone(config('booking.timezone'))->startOfDay();

        $blocks = $employee->weeklyAvailabilities()
            ->where('weekday', $localDate->isoWeekday())
            ->orderBy('start_time')
            ->get()
            ->map(fn ($block) => [$block->start_time, $block->end_time])
            ->all();

        $closed = $employee->availabilityExceptions()
            ->whereDate('exception_date', $localDate->toDateString())
            ->get()
            ->map(fn ($exception) => [$exception->start_time, $exception->end_time])
            ->all();

        // Only confirmed bookings occupy time; cancelled ones free their slot (TC-U17).
        $occupied = Booking::query()
            ->where('employee_id', $employee->id)
            ->where('status', BookingStatus::Confirmed)
            ->where('starts_at_utc', '<', $localDate->addDay()->utc())
            ->where('ends_at_utc', '>', $localDate->utc())
            ->when($ignoreBookingId, fn ($query) => $query->whereKeyNot($ignoreBookingId))
            ->get()
            ->map(fn (Booking $booking) => new TimeWindow($booking->starts_at_utc, $booking->ends_at_utc))
            ->all();

        return $this->generate($localDate, $blocks, $closed, $occupied, $durationMinutes, $nowUtc);
    }

    /**
     * Pure slot generator (no database access), so it can be unit-tested with fixed data.
     *
     * Walks each working block in slot-step increments and keeps a candidate
     * [start, start + duration) only when it:
     *   - lies wholly inside that one block (BR-05),
     *   - starts at least lead-time after now, on a date inside the horizon (BR-03),
     *   - overlaps no exception (BR-06) and no occupied booking (BR-07).
     * Cost is O(S x (E + B)) for S candidates, E exceptions and B bookings; all are small per day.
     *
     * @param  list<array{0: string, 1: string}>  $blocks  local working intervals ['09:00:00', '12:00:00']
     * @param  list<array{0: string, 1: string}>  $closed  local exception intervals on this date
     * @param  list<TimeWindow>  $occupied  UTC windows of confirmed bookings
     * @return list<CarbonImmutable> UTC start instants, ascending
     */
    public function generate(CarbonImmutable $localDate, array $blocks, array $closed, array $occupied, int $durationMinutes, CarbonImmutable $nowUtc): array
    {
        $timezone = config('booking.timezone');
        $step = config('booking.slot_step_minutes');
        $localDate = $localDate->setTimezone($timezone)->startOfDay();
        $today = $nowUtc->setTimezone($timezone)->startOfDay();

        // BR-03 horizon is counted in local calendar days; past dates have no slots either.
        if ($localDate->lt($today) || $localDate->gt($today->addDays(config('booking.horizon_days')))) {
            return [];
        }

        $earliestStart = $nowUtc->addMinutes(config('booking.lead_time_minutes'));

        // Local wall-clock time on this date -> UTC instant. Working hours are limited to
        // 06:00-22:00 (BR-12), which never contains Riga's 03:00/04:00 DST switch, so every
        // local time used here exists exactly once.
        $toUtc = fn (string $time) => CarbonImmutable::parse($localDate->toDateString().' '.$time, $timezone)->utc();

        $closedWindows = array_map(fn (array $interval) => new TimeWindow($toUtc($interval[0]), $toUtc($interval[1])), $closed);

        $starts = [];
        foreach ($blocks as [$blockStart, $blockEnd]) {
            $block = new TimeWindow($toUtc($blockStart), $toUtc($blockEnd));

            for ($start = $this->alignUp($block->start, $step); ; $start = $start->addMinutes($step)) {
                $candidate = TimeWindow::fromMinutes($start, $durationMinutes);

                // Every later candidate ends even later, so the rest of this block cannot fit either.
                if (! $block->contains($candidate)) {
                    break;
                }
                if ($start < $earliestStart) {
                    continue;
                }
                if ($candidate->overlapsAny($closedWindows) || $candidate->overlapsAny($occupied)) {
                    continue;
                }
                $starts[] = $start;
            }
        }

        usort($starts, fn ($a, $b) => $a <=> $b);

        return $starts;
    }

    /**
     * Rounds up to the next step boundary (BR-02). Done on the UTC timestamp, which gives
     * the same result as local time because Europe/Riga offsets are whole hours.
     */
    private function alignUp(CarbonImmutable $instant, int $stepMinutes): CarbonImmutable
    {
        $remainder = $instant->getTimestamp() % ($stepMinutes * 60);

        return $remainder === 0 ? $instant : $instant->addSeconds($stepMinutes * 60 - $remainder);
    }
}
