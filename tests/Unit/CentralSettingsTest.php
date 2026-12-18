<?php

use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;

/*
 * NFR-14: lead time, horizon and slot step come from config/booking.php,
 * so changing a setting changes behaviour without touching the algorithm.
 */

function generateWith(array $settings, string $date = NEXT_MONDAY, string $nowRiga = FROZEN_NOW_RIGA, int $duration = 30): array
{
    config(array_combine(array_map(fn ($key) => "booking.$key", array_keys($settings)), $settings));

    return array_map(
        fn ($start) => $start->setTimezone('Europe/Riga')->format('H:i'),
        (new AvailabilityService)->generate(CarbonImmutable::parse($date, 'Europe/Riga'), [['09:00:00', '10:00:00']], [], [], $duration, riga($nowRiga)),
    );
}

test('the lead time is read from configuration', function () {
    expect(generateWith(['lead_time_minutes' => 120], nowRiga: NEXT_MONDAY.' 07:30'))->toBe(['09:30'])
        ->and(generateWith(['lead_time_minutes' => 60], nowRiga: NEXT_MONDAY.' 07:30'))->toBe(['09:00', '09:15', '09:30']);
});

test('the horizon is read from configuration', function () {
    expect(generateWith(['horizon_days' => 60], date: '2027-01-15'))->not->toBe([])
        ->and(generateWith(['horizon_days' => 7], date: '2027-01-15'))->toBe([]);
});

test('the slot step is read from configuration', function () {
    expect(generateWith(['slot_step_minutes' => 30]))->toBe(['09:00', '09:30']);
});

test('the business timezone is configured as Europe/Riga and the app stores UTC', function () {
    expect(config('booking.timezone'))->toBe('Europe/Riga')
        ->and(config('app.timezone'))->toBe('UTC');
});
