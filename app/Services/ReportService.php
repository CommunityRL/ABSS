<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use Carbon\CarbonImmutable;

/**
 * FR-20: booking counts per status for a local date period, grouped by employee or service.
 */
class ReportService
{
    /**
     * @param  'employee'|'service'  $groupBy
     * @return list<array{label: string, counts: array<string, int>, total: int}> sorted by label
     */
    public function statusCounts(CarbonImmutable $fromLocalDate, CarbonImmutable $toLocalDate, string $groupBy): array
    {
        $timezone = config('booking.timezone');
        [$table, $key] = $groupBy === 'service' ? ['services', 'service_id'] : ['users', 'employee_id'];

        $rows = Booking::query()
            ->join($table, "$table.id", '=', "bookings.$key")
            // Whole local days [from 00:00, to + 1 day 00:00), converted to UTC.
            ->where('bookings.starts_at_utc', '>=', $fromLocalDate->setTimezone($timezone)->startOfDay()->utc())
            ->where('bookings.starts_at_utc', '<', $toLocalDate->setTimezone($timezone)->startOfDay()->addDay()->utc())
            ->groupBy("bookings.$key", "$table.name", 'bookings.status')
            ->selectRaw("bookings.$key as group_id, $table.name as label, bookings.status as status, COUNT(*) as aggregate")
            ->toBase()
            ->get();

        $empty = array_fill_keys(array_column(BookingStatus::cases(), 'value'), 0);
        $groups = [];
        foreach ($rows as $row) {
            $groups[$row->group_id] ??= ['label' => $row->label, 'counts' => $empty, 'total' => 0];
            $groups[$row->group_id]['counts'][$row->status] = (int) $row->aggregate;
            $groups[$row->group_id]['total'] += (int) $row->aggregate;
        }

        usort($groups, fn ($a, $b) => strcmp($a['label'], $b['label']));

        return $groups;
    }
}
