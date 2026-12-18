<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/*
 * TC-I06 / TC-I07 / NFR-05: real concurrent requests against MySQL/InnoDB.
 * Each attempt runs in its own PHP process with its own database connection, so
 * this exercises the SELECT ... FOR UPDATE employee lock, which a single-process
 * test (or SQLite) cannot prove. The workers use the real clock, so the fixture is
 * placed one week ahead.
 */

/**
 * Starts one worker per start time, releases them together, returns their JSON results.
 *
 * @param  list<CarbonImmutable>  $startsUtc
 * @return list<array{ok: bool, id?: int, error?: string}>
 */
function race(User $employee, Service $service, array $startsUtc): array
{
    $goAt = microtime(true) + 3; // time for every process to boot and connect first
    $env = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => config('database.connections.mysql.database')];

    $processes = array_map(function (CarbonImmutable $start) use ($employee, $service, $goAt, $env) {
        $customer = User::factory()->create();
        $process = new Process(
            [PHP_BINARY, __DIR__.'/book_worker.php', $customer->id, $employee->id, $service->id, $start->format('Y-m-d H:i:s'), (string) $goAt],
            base_path(),
            $env,
            null,
            60,
        );
        $process->start();

        return $process;
    }, $startsUtc);

    return array_map(function (Process $process) {
        $process->wait();
        $result = json_decode(trim($process->getOutput()), true);
        expect($result)->toBeArray("Worker failed: {$process->getErrorOutput()}{$process->getOutput()}");

        return $result;
    }, $processes);
}

/** Number of pairs of confirmed bookings of one employee whose intervals overlap. */
function overlappingPairs(): int
{
    return DB::table('bookings as a')
        ->join('bookings as b', fn ($join) => $join->on('a.employee_id', '=', 'b.employee_id')->whereColumn('a.id', '<', 'b.id'))
        ->where('a.status', 'confirmed')->where('b.status', 'confirmed')
        ->whereColumn('a.starts_at_utc', '<', 'b.ends_at_utc')
        ->whereColumn('a.ends_at_utc', '>', 'b.starts_at_utc')
        ->count();
}

beforeEach(function () {
    $this->day = CarbonImmutable::now('Europe/Riga')->addWeek()->startOfDay();
    $this->service = Service::factory()->create(['duration_minutes' => 30]);
    $this->employee = employeeFor($this->service, [[$this->day->isoWeekday(), '09:00', '17:00']]);
});

test('TC-I06 eight simultaneous requests for one slot give exactly one booking', function () {
    $slot = $this->day->setTime(10, 0)->utc();

    $results = race($this->employee, $this->service, array_fill(0, 8, $slot));

    $winners = array_filter($results, fn ($r) => $r['ok']);
    $losers = array_filter($results, fn ($r) => ! $r['ok']);
    expect($winners)->toHaveCount(1)
        ->and(array_unique(array_column($losers, 'error')))->toBe(['This slot is no longer available. Please choose another time.'])
        ->and(Booking::where('status', BookingStatus::Confirmed)->count())->toBe(1)
        ->and(overlappingPairs())->toBe(0);
});

test('TC-I06 partly overlapping simultaneous requests also give exactly one booking', function () {
    // 10:00-10:30 and 10:15-10:45 overlap each other, so only one of the four can win.
    // (09:45 would not do: it is adjacent to 10:15, so both could legitimately succeed.)
    [$a, $b] = [$this->day->setTime(10, 0)->utc(), $this->day->setTime(10, 15)->utc()];

    $results = race($this->employee, $this->service, [$a, $b, $a, $b]);

    expect(array_filter($results, fn ($r) => $r['ok']))->toHaveCount(1)
        ->and(overlappingPairs())->toBe(0);
});

test('TC-I07 simultaneous requests for adjacent slots all succeed', function () {
    $starts = [$this->day->setTime(10, 0)->utc(), $this->day->setTime(10, 30)->utc(), $this->day->setTime(11, 0)->utc()];

    $results = race($this->employee, $this->service, $starts);

    expect(array_filter($results, fn ($r) => $r['ok']))->toHaveCount(3)
        ->and(Booking::where('status', BookingStatus::Confirmed)->count())->toBe(3)
        ->and(overlappingPairs())->toBe(0);
});
