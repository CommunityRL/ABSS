<?php

use App\Services\AvailabilityService;
use App\Support\TimeWindow;
use Carbon\CarbonImmutable;

/*
 * ALG-01 pure generator. "now" is passed in explicitly (injectable clock), so these
 * tests need no database and no time travel.
 */

function slots(array $blocks, int $duration, array $closed = [], array $occupied = [], string $date = NEXT_MONDAY, string $nowRiga = FROZEN_NOW_RIGA): array
{
    $result = (new AvailabilityService)->generate(
        CarbonImmutable::parse($date, 'Europe/Riga'),
        $blocks,
        $closed,
        $occupied,
        $duration,
        riga($nowRiga),
    );

    return array_map(fn (CarbonImmutable $start) => $start->setTimezone('Europe/Riga')->format('H:i'), $result);
}

test('D.2 reference scenario gives exactly 09:00, 10:00, 11:00, 11:15, 11:30', function () {
    $booked = new TimeWindow(riga(NEXT_MONDAY.' 09:30'), riga(NEXT_MONDAY.' 10:00'));

    expect(slots([['09:00:00', '12:00:00']], 30, closed: [['10:30:00', '11:00:00']], occupied: [$booked]))
        ->toBe(['09:00', '10:00', '11:00', '11:15', '11:30']);
});

test('TC-U01 every start is on a quarter hour, even if a block starts off-grid', function () {
    $starts = slots([['09:10:00', '10:30:00']], 15);

    expect($starts)->toBe(['09:15', '09:30', '09:45', '10:00', '10:15']);
    foreach ($starts as $start) {
        expect((int) substr($start, 3) % 15)->toBe(0);
    }
});

test('TC-U04 a slot ending exactly at the block end is accepted', function () {
    expect(slots([['09:00:00', '13:00:00']], 240))->toBe(['09:00']);
});

test('TC-U05 a slot ending one minute after the block end is excluded', function () {
    // 09:30 + 30 min = 10:00, one minute past 09:59.
    expect(slots([['09:00:00', '09:59:00']], 30))->toBe(['09:00', '09:15']);
});

test('TC-U08 an exception that only partly covers a slot excludes it', function () {
    expect(slots([['09:00:00', '10:00:00']], 30, closed: [['09:20:00', '09:25:00']]))->toBe(['09:30']);
});

test('TC-U09 a start at now + 1h59m is rejected by the lead time', function () {
    expect(slots([['09:00:00', '10:00:00']], 30, date: NEXT_MONDAY, nowRiga: NEXT_MONDAY.' 07:01'))
        ->toBe(['09:15', '09:30']);
});

test('TC-U10 a start at exactly now + 2h is accepted', function () {
    expect(slots([['09:00:00', '10:00:00']], 30, date: NEXT_MONDAY, nowRiga: NEXT_MONDAY.' 07:00'))
        ->toBe(['09:00', '09:15', '09:30']);
});

test('TC-U11 dates beyond the 60-day horizon have no slots; day 60 still has', function () {
    // now = 2027-01-01; +60 days = 2027-03-02, +61 = 2027-03-03.
    expect(slots([['09:00:00', '10:00:00']], 60, date: '2027-03-02'))->toBe(['09:00'])
        ->and(slots([['09:00:00', '10:00:00']], 60, date: '2027-03-03'))->toBe([]);
});

it('returns nothing for a past date', function () {
    expect(slots([['09:00:00', '10:00:00']], 30, date: '2026-12-28'))->toBe([]);
});

test('TC-U14 local wall time maps to the right UTC instant in winter and summer', function () {
    $service = new AvailabilityService;
    $block = [['09:00:00', '09:30:00']];
    $winter = $service->generate(CarbonImmutable::parse('2027-01-04', 'Europe/Riga'), $block, [], [], 30, riga('2027-01-01 10:00'));
    $summer = $service->generate(CarbonImmutable::parse('2027-07-05', 'Europe/Riga'), $block, [], [], 30, riga('2027-07-01 10:00'));

    // Riga is UTC+2 in winter (EET) and UTC+3 in summer (EEST).
    expect($winter[0]->utc()->format('Y-m-d H:i'))->toBe('2027-01-04 07:00')
        ->and($summer[0]->utc()->format('Y-m-d H:i'))->toBe('2027-07-05 06:00');
});

it('keeps results sorted across several blocks', function () {
    expect(slots([['09:00:00', '09:30:00'], ['14:00:00', '14:30:00']], 30))->toBe(['09:00', '14:00']);
});
