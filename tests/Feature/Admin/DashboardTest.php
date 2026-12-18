<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;

beforeEach(fn () => freezeTime()); // Fri 01.01.2027 10:00 Riga

test('the admin start page lists today, and past bookings still waiting for an outcome', function () {
    $finished = Booking::factory()->at(riga('2026-12-30 09:00'))->create();
    $recorded = Booking::factory()->at(riga('2026-12-30 11:00'))->status(BookingStatus::Completed)->create();
    $today = Booking::factory()->at(riga('2027-01-01 15:00'))->create();
    $tomorrow = Booking::factory()->at(riga('2027-01-02 15:00'))->create();

    $page = $this->actingAs(User::factory()->admin()->create())->get(route('admin.dashboard'))->assertOk();

    $page->assertSee('Waiting for an outcome')
        ->assertSee(route('bookings.show', $finished))
        ->assertDontSee(route('bookings.show', $recorded))
        ->assertSee(route('bookings.show', $today))
        ->assertDontSee(route('bookings.show', $tomorrow));
    expect($page->viewData('awaitingCount'))->toBe(1)
        ->and($page->viewData('upcomingWeek'))->toBe(2);
});

test('recording an outcome from the start page removes it from the waiting list', function () {
    $finished = Booking::factory()->at(riga('2026-12-30 09:00'))->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->from(route('admin.dashboard'))
        ->post(route('admin.bookings.status', $finished), ['status' => 'no_show'])
        ->assertRedirect(route('admin.dashboard'));

    $this->get(route('admin.dashboard'))->assertDontSee('Waiting for an outcome');
    expect($finished->fresh()->status)->toBe(BookingStatus::NoShow);
});

test('the employee agenda groups appointments by day and marks today', function () {
    $employee = User::factory()->employee()->create();
    Booking::factory()->at(riga('2027-01-01 15:00'))->create(['employee_id' => $employee->id]);
    Booking::factory()->at(riga('2027-01-04 09:00'))->create(['employee_id' => $employee->id]);

    $this->actingAs($employee)->get(route('employee.dashboard'))->assertOk()
        ->assertSeeInOrder(['Friday 1 January', 'Today', '1 appointment', '15:00', 'Monday 4 January', '09:00']);
});
