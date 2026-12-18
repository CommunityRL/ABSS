<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\AvailabilityException;
use App\Models\Booking;
use App\Models\User;
use App\Models\WeeklyAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * ALG-04: weekly working intervals (FR-08) and date exceptions (FR-09).
 *
 * Follows the BookingService locking convention (employee row first), so a schedule
 * edit and a booking for the same employee can never interleave. A change that would
 * leave a future confirmed booking outside working time is rejected, never applied
 * with silent cancellations (BR-13, FR-22, FR-23).
 *
 * Format checks (HH:MM, 06:00-22:00, quarter-hours, start < end) are done by the
 * form requests; this class checks the rules that need the database.
 */
class ScheduleService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function addWeekly(User $actor, User $employee, int $weekday, string $start, string $end): WeeklyAvailability
    {
        [$start, $end] = [self::time($start), self::time($end)];

        return DB::transaction(function () use ($actor, $employee, $weekday, $start, $end) {
            $this->lockEmployee($employee);
            $this->assertNoBlockOverlap($employee, $weekday, $start, $end);

            // Adding working time cannot invalidate a booking, so no booking check is needed.
            $block = $employee->weeklyAvailabilities()->create(['weekday' => $weekday, 'start_time' => $start, 'end_time' => $end]);
            $this->audit->log($actor, 'AVAILABILITY_CREATED', $block, compact('weekday', 'start', 'end'));

            return $block;
        }, 3);
    }

    /** FR-08 "replace": change the times of one interval (weekday stays the same). */
    public function updateWeekly(User $actor, WeeklyAvailability $block, string $start, string $end): void
    {
        [$start, $end] = [self::time($start), self::time($end)];

        DB::transaction(function () use ($actor, $block, $start, $end) {
            $this->lockEmployee($block->employee);
            $block->refresh();
            $this->assertNoBlockOverlap($block->employee, $block->weekday, $start, $end, $block->id);

            $proposed = $this->otherBlocks($block);
            $proposed[] = [$start, $end];
            $this->assertFutureBookingsFit($block->employee, $block->weekday, $proposed);

            $before = [$block->start_time, $block->end_time];
            $block->update(['start_time' => $start, 'end_time' => $end]);
            $this->audit->log($actor, 'AVAILABILITY_UPDATED', $block, ['from' => $before, 'to' => [$start, $end]]);
        }, 3);
    }

    public function deleteWeekly(User $actor, WeeklyAvailability $block): void
    {
        DB::transaction(function () use ($actor, $block) {
            $this->lockEmployee($block->employee);
            $this->assertFutureBookingsFit($block->employee, $block->weekday, $this->otherBlocks($block));

            $block->delete();
            $this->audit->log($actor, 'AVAILABILITY_DELETED', $block, [
                'weekday' => $block->weekday, 'start' => $block->start_time, 'end' => $block->end_time,
            ]);
        }, 3);
    }

    public function addException(User $actor, User $employee, string $date, string $start, string $end, ?string $reason): AvailabilityException
    {
        [$start, $end] = [self::time($start), self::time($end)];
        $timezone = config('booking.timezone');

        if (CarbonImmutable::parse($date, $timezone)->lt(CarbonImmutable::now($timezone)->startOfDay())) {
            throw new BusinessRuleException('Unavailability cannot be added for a past date.');
        }

        return DB::transaction(function () use ($actor, $employee, $date, $start, $end, $reason, $timezone) {
            $this->lockEmployee($employee);

            // FR-23: the exception may not intersect any confirmed booking that has not ended yet.
            $conflict = Booking::query()
                ->where('employee_id', $employee->id)
                ->where('status', BookingStatus::Confirmed)
                ->where('ends_at_utc', '>', CarbonImmutable::now('UTC'))
                ->where('starts_at_utc', '<', CarbonImmutable::parse("$date $end", $timezone)->utc())
                ->where('ends_at_utc', '>', CarbonImmutable::parse("$date $start", $timezone)->utc())
                ->orderBy('starts_at_utc')
                ->first();
            if ($conflict) {
                throw $this->bookingConflict($conflict, 'overlaps this unavailability');
            }

            $exception = $employee->availabilityExceptions()->create([
                'exception_date' => $date, 'start_time' => $start, 'end_time' => $end, 'reason' => $reason,
            ]);
            $this->audit->log($actor, 'EXCEPTION_CREATED', $exception, compact('date', 'start', 'end'));

            return $exception;
        }, 3);
    }

    public function deleteException(User $actor, AvailabilityException $exception): void
    {
        DB::transaction(function () use ($actor, $exception) {
            // Removing unavailability only frees time; the lock keeps the convention uniform.
            $this->lockEmployee($exception->employee);
            $exception->delete();
            $this->audit->log($actor, 'EXCEPTION_DELETED', $exception, [
                'date' => $exception->exception_date->toDateString(),
            ]);
        }, 3);
    }

    /** BR-12: intervals of one employee on one weekday may touch but not overlap. */
    private function assertNoBlockOverlap(User $employee, int $weekday, string $start, string $end, ?int $ignoreId = null): void
    {
        $overlapping = $employee->weeklyAvailabilities()
            ->where('weekday', $weekday)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->exists();

        if ($overlapping) {
            throw new BusinessRuleException('This interval overlaps another working interval on the same day.');
        }
    }

    /**
     * FR-22 / BR-13: every future confirmed booking on $weekday must still fit wholly
     * inside one of the $proposed intervals. Each booking is checked on its own local date.
     *
     * @param  list<array{0: string, 1: string}>  $proposed  'HH:MM:SS' local intervals
     */
    private function assertFutureBookingsFit(User $employee, int $weekday, array $proposed): void
    {
        $timezone = config('booking.timezone');
        $future = Booking::query()
            ->where('employee_id', $employee->id)
            ->where('status', BookingStatus::Confirmed)
            ->where('starts_at_utc', '>=', CarbonImmutable::now('UTC'))
            ->orderBy('starts_at_utc')
            ->get();

        foreach ($future as $booking) {
            $start = $booking->starts_at_utc->setTimezone($timezone);
            if ($start->isoWeekday() !== $weekday) {
                continue;
            }
            // 'HH:MM:SS' strings compare correctly as text.
            $from = $start->format('H:i:s');
            $to = $booking->ends_at_utc->setTimezone($timezone)->format('H:i:s');

            $fits = false;
            foreach ($proposed as [$blockStart, $blockEnd]) {
                $fits = $fits || ($blockStart <= $from && $to <= $blockEnd);
            }
            if (! $fits) {
                throw $this->bookingConflict($booking, 'would fall outside working hours');
            }
        }
    }

    /** @return list<array{0: string, 1: string}> */
    private function otherBlocks(WeeklyAvailability $block): array
    {
        return WeeklyAvailability::query()
            ->where('employee_id', $block->employee_id)
            ->where('weekday', $block->weekday)
            ->whereKeyNot($block->id)
            ->get()
            ->map(fn ($other) => [$other->start_time, $other->end_time])
            ->all();
    }

    /** UC-03 alternative path: name the affected booking so staff can resolve it. */
    private function bookingConflict(Booking $booking, string $problem): BusinessRuleException
    {
        return new BusinessRuleException(sprintf(
            'Booking #%d on %s %s. Cancel or reschedule it first.',
            $booking->id,
            $booking->starts_at_utc->setTimezone(config('booking.timezone'))->format('d.m.Y H:i'),
            $problem,
        ));
    }

    private function lockEmployee(User $employee): void
    {
        User::whereKey($employee->id)->lockForUpdate()->first();
    }

    /** 'HH:MM' from forms -> 'HH:MM:SS' as MySQL returns it, so string comparisons agree. */
    private static function time(string $time): string
    {
        return strlen($time) === 5 ? $time.':00' : $time;
    }
}
