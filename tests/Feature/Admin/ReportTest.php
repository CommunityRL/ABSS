<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use App\Services\ReportService;
use Carbon\CarbonImmutable;

test('TC-U18 status counts per employee and per service match a known fixture', function () {
    $haircut = Service::factory()->create(['name' => 'Haircut']);
    $colour = Service::factory()->create(['name' => 'Colour']);
    $anna = User::factory()->employee()->create(['name' => 'Anna']);
    $janis = User::factory()->employee()->create(['name' => 'Janis']);

    $make = fn (User $employee, Service $service, BookingStatus $status, string $when = '2027-01-10 10:00') => Booking::factory()
        ->at(riga($when))->status($status)->create(['employee_id' => $employee->id, 'service_id' => $service->id]);

    $make($anna, $haircut, BookingStatus::Completed);
    $make($anna, $haircut, BookingStatus::Completed);
    $make($anna, $colour, BookingStatus::NoShow);
    $make($janis, $haircut, BookingStatus::Cancelled);
    $make($janis, $haircut, BookingStatus::Confirmed);
    $make($janis, $haircut, BookingStatus::Confirmed, '2027-02-10 10:00'); // outside the period

    $report = new ReportService;
    $from = CarbonImmutable::parse('2027-01-01', 'Europe/Riga');
    $to = CarbonImmutable::parse('2027-01-31', 'Europe/Riga');

    expect($report->statusCounts($from, $to, 'employee'))->toBe([
        ['label' => 'Anna', 'counts' => ['confirmed' => 0, 'cancelled' => 0, 'completed' => 2, 'no_show' => 1], 'total' => 3],
        ['label' => 'Janis', 'counts' => ['confirmed' => 1, 'cancelled' => 1, 'completed' => 0, 'no_show' => 0], 'total' => 2],
    ])->and($report->statusCounts($from, $to, 'service'))->toBe([
        ['label' => 'Colour', 'counts' => ['confirmed' => 0, 'cancelled' => 0, 'completed' => 0, 'no_show' => 1], 'total' => 1],
        ['label' => 'Haircut', 'counts' => ['confirmed' => 1, 'cancelled' => 1, 'completed' => 2, 'no_show' => 0], 'total' => 4],
    ]);
});

test('period boundaries are whole local days', function () {
    $service = Service::factory()->create();
    // 00:30 Riga on 1 Feb is still 31 Jan in UTC; it belongs to February locally.
    Booking::factory()->at(riga('2027-02-01 00:30'))->create(['service_id' => $service->id]);

    $january = (new ReportService)->statusCounts(CarbonImmutable::parse('2027-01-01', 'Europe/Riga'), CarbonImmutable::parse('2027-01-31', 'Europe/Riga'), 'service');

    expect($january)->toBe([]);
});

test('the reports page shows grouped counts', function () {
    freezeTime();
    $service = Service::factory()->create(['name' => 'Haircut']);
    Booking::factory()->at(riga('2027-01-01 09:00'))->status(BookingStatus::Completed)->create(['service_id' => $service->id]);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.reports', ['from' => '2027-01-01', 'to' => '2027-01-31', 'group' => 'service']))
        ->assertOk()->assertSeeInOrder(['Haircut', '0', '0', '1', '0', '1']);
});

test('the report downloads as CSV, with formula-like names neutralised', function () {
    freezeTime();
    $service = Service::factory()->create(['name' => '=HYPERLINK("x")']);
    Booking::factory()->at(riga('2027-01-01 09:00'))->status(BookingStatus::Completed)->create(['service_id' => $service->id]);

    $response = $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.reports', ['from' => '2027-01-01', 'to' => '2027-01-31', 'group' => 'service', 'format' => 'csv']));

    $response->assertOk()->assertDownload('abss-report-2027-01-01-to-2027-01-31-by-service.csv');
    expect(explode("\n", trim($response->streamedContent())))->toBe([
        'Service,confirmed,cancelled,completed,no_show,total',
        '"\'=HYPERLINK(""x"")",0,0,1,0,1',
    ]);
});

test('the report CSV is for administrators only', function () {
    $this->actingAs(User::factory()->employee()->create())->get(route('admin.reports', ['format' => 'csv']))->assertForbidden();
});
