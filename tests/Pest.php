<?php

use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Feature tests run against the MySQL test database (phpunit.xml: abss_test), never SQLite,
// so CHECK constraints and row locking behave as in production (SDD 10.2).
pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

// Unit tests boot Laravel (for config) but never touch the database.
pest()->extend(TestCase::class)->in('Unit');

// Integration tests start separate processes (concurrency, backup tools) that must see committed fixture data,
// so they migrate a real (non-transactional) database instead of RefreshDatabase.
pest()->extend(TestCase::class)->use(DatabaseMigrations::class)->in('Integration');

/*
 * Shared fixtures. The default frozen "now" is Friday 2027-01-01 10:00 Riga (08:00 UTC),
 * so Monday 2027-01-04 is beyond the 2-hour lead time and inside the 60-day horizon.
 */
const FROZEN_NOW_RIGA = '2027-01-01 10:00';
const NEXT_MONDAY = '2027-01-04';

/** Europe/Riga wall-clock 'Y-m-d H:i' -> UTC instant. */
function riga(string $localDateTime): CarbonImmutable
{
    return CarbonImmutable::parse($localDateTime, 'Europe/Riga')->utc();
}

function freezeTime(string $localDateTime = FROZEN_NOW_RIGA): void
{
    test()->travelTo(riga($localDateTime));
}

/**
 * Active employee assigned to $service, working the given weekly blocks.
 *
 * @param  list<array{0: int, 1: string, 2: string}>  $weekly  [weekday, start, end]
 */
function employeeFor(Service $service, array $weekly = [[1, '09:00', '17:00']]): User
{
    $employee = User::factory()->employee()->create();
    $employee->services()->attach($service);
    foreach ($weekly as [$day, $start, $end]) {
        $employee->weeklyAvailabilities()->create(['weekday' => $day, 'start_time' => $start, 'end_time' => $end]);
    }

    return $employee;
}

/** POST a booking request as $customer for a Riga local start time. */
function bookAs(User $customer, User $employee, Service $service, string $localStart)
{
    return test()->actingAs($customer)->post('/bookings', [
        'service_id' => $service->id,
        'employee_id' => $employee->id,
        'starts_at' => riga($localStart)->format('Y-m-d H:i:s'),
    ]);
}
