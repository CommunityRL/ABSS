<?php

use App\Enums\BookingStatus;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;

beforeEach(function () {
    freezeTime();
    $this->service = Service::factory()->create();
    $this->employee = employeeFor($this->service);
    $this->colleague = employeeFor($this->service);
    $this->admin = User::factory()->admin()->create();
});

test('TC-I11 an employee cannot open another employee\'s appointment', function () {
    $theirs = Booking::factory()->create(['employee_id' => $this->colleague->id, 'service_id' => $this->service->id]);

    $this->actingAs($this->employee)->get(route('bookings.show', $theirs))->assertForbidden();
    $this->actingAs($this->employee)->post(route('bookings.cancel', $theirs))->assertForbidden();
});

test('FR-16 an employee lists only own appointments, with the customer name', function () {
    $customer = User::factory()->create(['name' => 'Visible Customer']);
    Booking::factory()->at(riga(NEXT_MONDAY.' 10:00'))
        ->create(['employee_id' => $this->employee->id, 'service_id' => $this->service->id, 'customer_id' => $customer->id]);
    Booking::factory()->at(riga(NEXT_MONDAY.' 11:00'))
        ->create(['employee_id' => $this->colleague->id, 'service_id' => $this->service->id, 'customer_id' => User::factory()->create(['name' => 'Hidden Customer'])->id]);

    $this->actingAs($this->employee)->get(route('employee.dashboard', ['from' => NEXT_MONDAY, 'to' => NEXT_MONDAY]))
        ->assertOk()
        ->assertSee('Visible Customer')
        ->assertDontSee('Hidden Customer');
});

test('an employee can open own appointment details', function () {
    $own = Booking::factory()->create(['employee_id' => $this->employee->id, 'service_id' => $this->service->id]);

    $this->actingAs($this->employee)->get(route('bookings.show', $own))->assertOk();
});

test('TC-I12 admin filters bookings and marks a past booking completed', function () {
    $past = Booking::factory()->at(riga('2026-12-30 10:00'))
        ->create(['employee_id' => $this->employee->id, 'service_id' => $this->service->id, 'service_name_snapshot' => 'Past one']);
    Booking::factory()->at(riga('2026-12-30 10:00'))
        ->create(['employee_id' => $this->colleague->id, 'service_id' => $this->service->id, 'service_name_snapshot' => 'Other employee']);

    $this->actingAs($this->admin)->get(route('admin.bookings.index', ['employee' => $this->employee->id, 'from' => '2026-12-30', 'to' => '2026-12-30']))
        ->assertOk()->assertSee('Past one')->assertDontSee('Other employee');

    $this->actingAs($this->admin)->post(route('admin.bookings.status', $past), ['status' => 'completed'])->assertSessionHas('status');

    expect($past->fresh()->status)->toBe(BookingStatus::Completed)
        ->and(AuditLog::where('action', 'BOOKING_STATUS_CHANGED')->where('subject_id', $past->id)->exists())->toBeTrue();
});

test('FR-17 admin filters by status and customer', function () {
    $alice = User::factory()->create(['name' => 'Alice Findme']);
    Booking::factory()->create(['customer_id' => $alice->id, 'service_id' => $this->service->id, 'service_name_snapshot' => 'Alice visit']);
    Booking::factory()->status(BookingStatus::Cancelled)->create(['service_id' => $this->service->id, 'service_name_snapshot' => 'Cancelled visit']);

    $this->actingAs($this->admin)->get(route('admin.bookings.index', ['customer' => 'findme']))
        ->assertSee('Alice visit')->assertDontSee('Cancelled visit');
    $this->actingAs($this->admin)->get(route('admin.bookings.index', ['status' => 'cancelled']))
        ->assertSee('Cancelled visit')->assertDontSee('Alice visit');
});

test('BR-10 a future booking cannot be marked completed or no-show', function (string $outcome) {
    $future = Booking::factory()->at(riga(NEXT_MONDAY.' 10:00'))->create(['service_id' => $this->service->id]);

    $this->actingAs($this->admin)->post(route('admin.bookings.status', $future), ['status' => $outcome])->assertSessionHas('error');
    expect($future->fresh()->status)->toBe(BookingStatus::Confirmed);
})->with(['completed', 'no_show']);

test('an outcome cannot be any other status', function () {
    $past = Booking::factory()->at(riga('2026-12-30 10:00'))->create(['service_id' => $this->service->id]);

    $this->actingAs($this->admin)->post(route('admin.bookings.status', $past), ['status' => 'cancelled'])->assertSessionHasErrors('status');
});

test('an admin may cancel a booking inside the 24-hour customer deadline', function () {
    $soon = Booking::factory()->at(riga('2027-01-01 15:00'))->create(['service_id' => $this->service->id]);

    $this->actingAs($this->admin)->post(route('bookings.cancel', $soon))->assertSessionHas('status');
    expect($soon->fresh()->status)->toBe(BookingStatus::Cancelled);
});

test('employees record outcomes only through their own page, and customers not at all', function () {
    $past = Booking::factory()->at(riga('2026-12-30 10:00'))->create(['employee_id' => $this->employee->id, 'service_id' => $this->service->id]);

    $this->actingAs($this->employee)->post(route('admin.bookings.status', $past), ['status' => 'completed'])->assertForbidden();
    $this->actingAs($past->customer)->post(route('admin.bookings.status', $past), ['status' => 'completed'])->assertForbidden();
    $this->actingAs($past->customer)->post(route('employee.bookings.status', $past), ['status' => 'completed'])->assertForbidden();
    expect($past->fresh()->status)->toBe(BookingStatus::Confirmed);
});

test('TC-I13 create, reschedule and cancel each leave an audit record with actor and subject', function () {
    $customer = User::factory()->create();
    bookAs($customer, $this->employee, $this->service, NEXT_MONDAY.' 10:00');
    $booking = Booking::sole();
    $this->actingAs($customer)->post(route('bookings.reschedule', $booking), ['starts_at' => riga(NEXT_MONDAY.' 11:00')->format('Y-m-d H:i:s')]);
    $this->actingAs($customer)->post(route('bookings.cancel', $booking));

    $logs = AuditLog::where('subject_type', 'Booking')->where('subject_id', $booking->id)->orderBy('id')->get();
    expect($logs->pluck('action')->all())->toBe(['BOOKING_CREATED', 'BOOKING_RESCHEDULED', 'BOOKING_CANCELLED'])
        ->and($logs->pluck('actor_id')->unique()->all())->toBe([$customer->id]);

    $this->actingAs($this->admin)->get(route('admin.audit'))->assertOk()->assertSee('BOOKING_RESCHEDULED');
});
