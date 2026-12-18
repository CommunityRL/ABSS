<?php

use App\Enums\BookingStatus;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;

beforeEach(function () {
    freezeTime();
    $this->service = Service::factory()->create(['name' => 'Haircut', 'duration_minutes' => 30, 'price_cents' => 2500]);
    $this->employee = employeeFor($this->service);
    $this->customer = User::factory()->create();
});

test('TC-I05 a customer books a valid slot: one confirmed booking with server-side snapshots', function () {
    bookAs($this->customer, $this->employee, $this->service, NEXT_MONDAY.' 10:00')
        ->assertRedirect()->assertSessionHas('status');

    $booking = Booking::sole();
    expect($booking->status)->toBe(BookingStatus::Confirmed)
        ->and($booking->customer_id)->toBe($this->customer->id)
        ->and($booking->service_name_snapshot)->toBe('Haircut')
        ->and($booking->duration_minutes_snapshot)->toBe(30)
        ->and($booking->price_cents_snapshot)->toBe(2500)
        ->and(AuditLog::where('action', 'BOOKING_CREATED')->where('subject_id', $booking->id)->exists())->toBeTrue();
});

test('TC-I19 stored instants are UTC and render back as the chosen Riga time', function () {
    bookAs($this->customer, $this->employee, $this->service, NEXT_MONDAY.' 10:00');

    $booking = Booking::sole();
    // Raw column values, without Eloquent casts.
    $row = Booking::query()->toBase()->first();
    expect($row->starts_at_utc)->toBe('2027-01-04 08:00:00')
        ->and($row->ends_at_utc)->toBe('2027-01-04 08:30:00');

    $this->actingAs($this->customer)->get(route('bookings.show', $booking))
        ->assertSee('Mon 04.01.2027 10:00');
});

test('FR-26 / BR-11 a submitted customer_id, price or duration is ignored', function () {
    $victim = User::factory()->create();

    $this->actingAs($this->customer)->post('/bookings', [
        'service_id' => $this->service->id,
        'employee_id' => $this->employee->id,
        'starts_at' => riga(NEXT_MONDAY.' 10:00')->format('Y-m-d H:i:s'),
        'customer_id' => $victim->id,
        'price_cents_snapshot' => 1,
        'duration_minutes_snapshot' => 240,
    ]);

    $booking = Booking::sole();
    expect($booking->customer_id)->toBe($this->customer->id)
        ->and($booking->price_cents_snapshot)->toBe(2500)
        ->and($booking->duration_minutes_snapshot)->toBe(30);
});

test('TC-U15 editing the service later leaves booking snapshots unchanged', function () {
    bookAs($this->customer, $this->employee, $this->service, NEXT_MONDAY.' 10:00');
    $this->service->update(['name' => 'Premium cut', 'duration_minutes' => 60, 'price_cents' => 9900]);

    $booking = Booking::sole();
    expect($booking->service_name_snapshot)->toBe('Haircut')
        ->and($booking->duration_minutes_snapshot)->toBe(30)
        ->and($booking->price_cents_snapshot)->toBe(2500);
});

test('UC-01 A2 a slot that is already taken is rejected with a clear message', function () {
    bookAs($this->customer, $this->employee, $this->service, NEXT_MONDAY.' 10:00');

    bookAs(User::factory()->create(), $this->employee, $this->service, NEXT_MONDAY.' 10:15')
        ->assertRedirect()
        ->assertSessionHas('error', 'This slot is no longer available. Please choose another time.');

    expect(Booking::count())->toBe(1);
});

test('TC-U17 a cancelled booking does not block its slot', function () {
    Booking::factory()->at(riga(NEXT_MONDAY.' 10:00'))->status(BookingStatus::Cancelled)
        ->create(['employee_id' => $this->employee->id, 'service_id' => $this->service->id]);

    bookAs($this->customer, $this->employee, $this->service, NEXT_MONDAY.' 10:00')->assertSessionHasNoErrors();

    expect(Booking::where('status', BookingStatus::Confirmed)->count())->toBe(1);
});

test('TC-I20 a malformed start time gives a validation error, not a server error', function () {
    $this->actingAs($this->customer)->post('/bookings', [
        'service_id' => $this->service->id,
        'employee_id' => $this->employee->id,
        'starts_at' => 'next monday-ish',
    ])->assertSessionHasErrors('starts_at');

    expect(Booking::count())->toBe(0);
});

test('TC-I20 / BR-04 an employee not assigned to the service is rejected safely', function () {
    $other = Service::factory()->create();

    bookAs($this->customer, $this->employee, $other, NEXT_MONDAY.' 10:00')
        ->assertRedirect()
        ->assertSessionHas('error', 'This employee does not currently offer this service.');

    expect(Booking::count())->toBe(0);
});

test('BR-04 inactive services and inactive employees cannot be booked', function (string $what) {
    $what === 'service'
        ? $this->service->update(['is_active' => false])
        : $this->employee->forceFill(['is_active' => false])->save();

    bookAs($this->customer, $this->employee, $this->service, NEXT_MONDAY.' 10:00')
        ->assertSessionHas('error');

    expect(Booking::count())->toBe(0);
})->with(['service', 'employee']);

test('BR-02 a start that is not on a quarter hour is rejected', function () {
    bookAs($this->customer, $this->employee, $this->service, NEXT_MONDAY.' 10:05')->assertSessionHas('error');

    expect(Booking::count())->toBe(0);
});

test('BR-03 a start inside the 2-hour lead time is rejected', function () {
    freezeTime(NEXT_MONDAY.' 08:30');

    bookAs($this->customer, $this->employee, $this->service, NEXT_MONDAY.' 10:15')->assertSessionHas('error');
    bookAs($this->customer, $this->employee, $this->service, NEXT_MONDAY.' 10:30')->assertSessionMissing('error');

    expect(Booking::count())->toBe(1);
});

test('only customers can reach the booking routes', function (string $role) {
    $user = User::factory()->{$role}()->create();

    bookAs($user, $this->employee, $this->service, NEXT_MONDAY.' 10:00')->assertForbidden();
    expect(Booking::count())->toBe(0);
})->with(['employee', 'admin']);

test('FR-10 the availability page lists free local times for the chosen employee and date', function () {
    Booking::factory()->at(riga(NEXT_MONDAY.' 09:00'))
        ->create(['employee_id' => $this->employee->id, 'service_id' => $this->service->id]);

    $this->actingAs($this->customer)
        ->get(route('availability', ['service' => $this->service->id, 'employee' => $this->employee->id, 'date' => NEXT_MONDAY]))
        ->assertOk()
        ->assertDontSee('value="'.riga(NEXT_MONDAY.' 09:00')->format('Y-m-d H:i:s').'"', false)
        ->assertSee('value="'.riga(NEXT_MONDAY.' 09:30')->format('Y-m-d H:i:s').'"', false)
        ->assertSee('16:30');
});

test('UC-01 A4 a guest is sent to login before booking', function () {
    $this->get(route('availability', ['service' => $this->service->id]))->assertRedirect(route('login'));
});

test('a note over 500 characters is rejected with a visible error next to the field', function () {
    $this->actingAs($this->customer)
        ->from(route('availability', ['service' => $this->service->id, 'employee' => $this->employee->id, 'date' => NEXT_MONDAY]))
        ->followingRedirects()
        ->post(route('bookings.store'), [
            'service_id' => $this->service->id,
            'employee_id' => $this->employee->id,
            'starts_at' => riga(NEXT_MONDAY.' 10:00')->utc()->format('Y-m-d H:i:s'),
            'customer_note' => str_repeat('x', 501),
        ])
        ->assertSee('id="customer_note-error"', false)
        ->assertSee('aria-invalid="true"', false);

    expect(Booking::count())->toBe(0);
});

test('a malformed or impossible date in the slot page URL falls back to today instead of redirecting away', function () {
    foreach (['abc', '2027-02-31'] as $date) {
        $this->actingAs($this->customer)
            ->get(route('availability', ['service' => $this->service->id, 'employee' => $this->employee->id, 'date' => $date]))
            ->assertOk()
            ->assertSee('value="2027-01-01"', false);
    }
});

test('the day strip shows days without working hours as closed, not as links', function () {
    // Employee works Mondays only; frozen today is Friday 2027-01-01.
    $page = $this->actingAs($this->customer)
        ->get(route('availability', ['service' => $this->service->id, 'employee' => $this->employee->id, 'date' => NEXT_MONDAY]));

    $page->assertOk()
        ->assertSee('January, closed')
        ->assertDontSee('date=2027-01-02', false)  // Saturday: no link
        ->assertSee('date=2027-01-04', false);     // Monday: link
});
