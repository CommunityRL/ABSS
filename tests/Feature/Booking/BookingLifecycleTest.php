<?php

use App\Enums\BookingStatus;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;

beforeEach(function () {
    freezeTime();
    $this->service = Service::factory()->create(['duration_minutes' => 30]);
    $this->employee = employeeFor($this->service);
    $this->customer = User::factory()->create();
    $this->booking = Booking::factory()->at(riga(NEXT_MONDAY.' 10:00'))->create([
        'customer_id' => $this->customer->id,
        'employee_id' => $this->employee->id,
        'service_id' => $this->service->id,
    ]);
});

function cancel(User $as, Booking $booking)
{
    return test()->actingAs($as)->post(route('bookings.cancel', $booking));
}

function reschedule(User $as, Booking $booking, string $localStart)
{
    return test()->actingAs($as)->post(route('bookings.reschedule', $booking), [
        'starts_at' => riga($localStart)->format('Y-m-d H:i:s'),
    ]);
}

test('TC-I08 cancelling a future booking frees its slot', function () {
    cancel($this->customer, $this->booking)->assertSessionHas('status');

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($this->booking->fresh()->cancelled_at_utc)->not->toBeNull();

    bookAs(User::factory()->create(), $this->employee, $this->service, NEXT_MONDAY.' 10:00')->assertSessionMissing('error');
});

test('TC-U12 cancelling exactly 24 hours before the start is allowed', function () {
    freezeTime('2027-01-03 10:00');

    cancel($this->customer, $this->booking)->assertSessionMissing('error');
    expect($this->booking->fresh()->status)->toBe(BookingStatus::Cancelled);
});

test('TC-U13 cancelling 23h59m before the start is rejected', function () {
    freezeTime('2027-01-03 10:01');

    cancel($this->customer, $this->booking)->assertSessionHas('error');
    expect($this->booking->fresh()->status)->toBe(BookingStatus::Confirmed);
});

test('BR-09 a cancelled booking cannot be cancelled or rescheduled again', function () {
    $this->booking->forceFill(['status' => BookingStatus::Cancelled])->save();

    cancel($this->customer, $this->booking)->assertSessionHas('error', 'Only confirmed bookings can be changed.');
    reschedule($this->customer, $this->booking, NEXT_MONDAY.' 14:00')->assertSessionHas('error');
});

test('TC-I09 rescheduling keeps the booking id, moves the times and writes an audit record', function () {
    reschedule($this->customer, $this->booking, NEXT_MONDAY.' 14:00')->assertSessionHas('status');

    $moved = $this->booking->fresh();
    expect(Booking::count())->toBe(1)
        ->and($moved->starts_at_utc->equalTo(riga(NEXT_MONDAY.' 14:00')))->toBeTrue()
        ->and($moved->ends_at_utc->equalTo(riga(NEXT_MONDAY.' 14:30')))->toBeTrue()
        ->and(AuditLog::where('action', 'BOOKING_RESCHEDULED')->where('subject_id', $moved->id)->exists())->toBeTrue();
});

test('rescheduling may overlap the booking\'s own old interval', function () {
    reschedule($this->customer, $this->booking, NEXT_MONDAY.' 10:15')->assertSessionMissing('error');

    expect($this->booking->fresh()->starts_at_utc->equalTo(riga(NEXT_MONDAY.' 10:15')))->toBeTrue();
});

test('TC-I10 rescheduling onto an occupied time changes nothing', function () {
    Booking::factory()->at(riga(NEXT_MONDAY.' 14:00'))
        ->create(['employee_id' => $this->employee->id, 'service_id' => $this->service->id]);

    reschedule($this->customer, $this->booking, NEXT_MONDAY.' 14:00')->assertSessionHas('error');

    expect($this->booking->fresh()->starts_at_utc->equalTo(riga(NEXT_MONDAY.' 10:00')))->toBeTrue();
});

test('ALG-03 rescheduling uses the booked duration, not the current catalog duration', function () {
    $this->service->update(['duration_minutes' => 240]);

    // 16:30-17:00 fits the 30-minute snapshot; a 240-minute duration would not fit.
    reschedule($this->customer, $this->booking, NEXT_MONDAY.' 16:30')->assertSessionMissing('error');

    expect($this->booking->fresh()->ends_at_utc->equalTo(riga(NEXT_MONDAY.' 17:00')))->toBeTrue();
});

test('BR-08 rescheduling inside 24 hours is rejected', function () {
    freezeTime('2027-01-03 12:00');

    reschedule($this->customer, $this->booking, NEXT_MONDAY.' 14:00')->assertSessionHas('error');
    expect($this->booking->fresh()->starts_at_utc->equalTo(riga(NEXT_MONDAY.' 10:00')))->toBeTrue();
});

test('TC-I02 a customer cannot see or change another customer\'s booking', function () {
    $intruder = User::factory()->create();

    $this->actingAs($intruder)->get(route('bookings.show', $this->booking))->assertForbidden();
    cancel($intruder, $this->booking)->assertForbidden();
    reschedule($intruder, $this->booking, NEXT_MONDAY.' 14:00')->assertForbidden();
    $this->actingAs($intruder)->get(route('bookings.reschedule', $this->booking))->assertForbidden();

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Confirmed);
});

test('FR-13 the customer sees own upcoming and past bookings only', function () {
    $mine = Booking::factory()->at(riga('2026-12-20 10:00'))->status(BookingStatus::Completed)
        ->create(['customer_id' => $this->customer->id, 'service_name_snapshot' => 'Old visit']);
    Booking::factory()->create(['service_name_snapshot' => 'Someone else']);

    $this->actingAs($this->customer)->get(route('bookings.index'))
        ->assertOk()
        ->assertSeeInOrder(['Upcoming', 'Mon 04.01.2027 10:00', 'Past', 'Old visit'])
        ->assertDontSee('Someone else');
});

test('the reschedule page offers free times for the same employee', function () {
    $this->actingAs($this->customer)->get(route('bookings.reschedule', [$this->booking, 'date' => NEXT_MONDAY]))
        ->assertOk()
        ->assertSee('value="'.riga(NEXT_MONDAY.' 10:00')->format('Y-m-d H:i:s').'"', false);
});

test('BR-09 inside the deadline the customer is not offered cancel or reschedule', function () {
    freezeTime('2027-01-03 10:01');

    $this->actingAs($this->customer)->get(route('bookings.show', $this->booking))
        ->assertOk()
        ->assertDontSee('Cancel booking')
        ->assertDontSee(route('bookings.reschedule', $this->booking))
        ->assertSee('can no longer be changed online');

    $this->actingAs($this->customer)->get(route('bookings.reschedule', $this->booking))
        ->assertRedirect(route('bookings.show', $this->booking))
        ->assertSessionHas('error');
});
