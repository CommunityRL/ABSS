<?php

use App\Support\TimeWindow;
use Carbon\CarbonImmutable;

function window(string $from, string $to): TimeWindow
{
    return new TimeWindow(CarbonImmutable::parse("2027-01-04 $from"), CarbonImmutable::parse("2027-01-04 $to"));
}

test('TC-U06 adjacent windows do not overlap (half-open intervals)', function () {
    expect(window('10:00', '10:30')->overlaps(window('10:30', '11:00')))->toBeFalse()
        ->and(window('10:30', '11:00')->overlaps(window('10:00', '10:30')))->toBeFalse();
});

test('TC-U07 a one-minute overlap is a conflict', function () {
    expect(window('10:00', '10:30')->overlaps(window('10:29', '11:00')))->toBeTrue()
        ->and(window('10:29', '11:00')->overlaps(window('10:00', '10:30')))->toBeTrue();
});

it('detects containment including shared boundaries', function () {
    expect(window('09:00', '12:00')->contains(window('11:30', '12:00')))->toBeTrue()
        ->and(window('09:00', '12:00')->contains(window('11:45', '12:15')))->toBeFalse();
});

it('rejects empty or reversed windows', function () {
    window('10:00', '10:00');
})->throws(InvalidArgumentException::class);
