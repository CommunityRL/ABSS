<?php

/*
 * Central scheduling settings (NFR-14). Business rules read these values;
 * nothing else in the code repeats them as magic numbers.
 */
return [
    // BR-14: schedules are interpreted in this zone; instants are stored in UTC.
    'timezone' => 'Europe/Riga',

    // BR-02: slot step and quarter-hour alignment.
    'slot_step_minutes' => 15,

    // BR-01: allowed service durations (multiples of the slot step).
    'min_duration_minutes' => 15,
    'max_duration_minutes' => 240,

    // BR-03: earliest start relative to now, and how many local calendar days ahead.
    'lead_time_minutes' => 120,
    'horizon_days' => 60,

    // BR-08: customer cancel/reschedule cut-off before the booked start.
    'change_deadline_hours' => 24,

    // CR-07: a reminder is sent this many hours before the start (to bookings made earlier than that).
    'reminder_hours' => 24,

    // BR-12: weekly working intervals must stay inside this local window.
    'work_day_start' => '06:00',
    'work_day_end' => '22:00',
];
